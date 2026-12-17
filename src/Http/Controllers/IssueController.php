<?php

namespace Phpguard\Laracheck\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Phpguard\Laracheck\Models\Issue;
use Phpguard\Laracheck\Models\IssueActivity;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Support\I18n;
use Phpguard\Laracheck\Support\Period;
use Phpguard\Laracheck\Support\Stats;

class IssueController extends Controller
{
    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), Issue::STATUSES, true) ? $request->query('status') : 'unresolved';
        $search = trim((string) $request->query('q'));
        $platform = in_array($request->query('platform'), Issue::PLATFORMS, true) ? $request->query('platform') : null;
        $filtered = fn () => Db::search(Issue::query(), ['exception_class', 'message', 'file'], $search)
            ->when($platform, fn ($q) => $q->where('platform', $platform));

        $assignee = (string) $request->query('assignee');
        $me = $request->user()?->email;
        $issues = $filtered()->where('status', $status)
            ->when($assignee === 'none', fn ($q) => $q->whereNull('assignee'))
            ->when($assignee === 'me' && $me, fn ($q) => $q->where('assignee', $me))
            ->when(! in_array($assignee, ['', 'none', 'me'], true), fn ($q) => $q->where('assignee', $assignee))
            ->when($request->query('release'), fn ($q, $release) => $q->where('first_release', (string) $release))->orderByDesc('last_seen_at')->paginate(30)->withQueryString();
        $counts = $filtered()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

        return view('laracheck::issues.index', compact('issues', 'status', 'counts', 'search', 'platform', 'assignee', 'me'));
    }

    public function show(Request $request, Issue $issue): View
    {
        $period = Period::fromRequest($request);

        $event = $request->query('event')
            ? $issue->events()->findOrFail($request->query('event'))
            : $issue->events()->orderByDesc('occurred_at')->first();

        return view('laracheck::issues.show', [
            'issue' => $issue,
            'period' => $period,
            'event' => $event,
            'recentEvents' => $issue->events()->orderByDesc('occurred_at')->limit(20)
                ->get(['id', 'occurred_at', 'environment', 'release', 'server', 'user_identifier', 'trace_id', 'session_id']),
            'usersAffected' => $issue->events()->whereNotNull('user_identifier')->distinct()->count('user_identifier'),
            'series' => Stats::series(Db::table('issue_events')->where('issue_id', $issue->id)->where('occurred_at', '>=', $period->since), $period),
            'activities' => $issue->activities()->orderBy('id')->get(),
            'people' => collect([$request->user()?->email, ...(array) config('laracheck.allowed_emails', [])])
                ->merge(Issue::whereNotNull('assignee')->distinct()->limit(50)->pluck('assignee'))
                ->filter()->unique()->values(),
            'github' => self::githubUrl($issue, $event),
            'session' => $event?->session_id ? Db::table('browser_sessions')->where('id', $event->session_id)->first() : null,
            'hasTrace' => $event?->trace_id && (Db::table('request_events')->where('trace_id', $event->trace_id)->exists()
                || Db::table('job_events')->where('trace_id', $event->trace_id)->exists()),
        ]);
    }

    public function update(Request $request, Issue $issue): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in([...Issue::STATUSES, 'resolved_next'])],
            'snooze' => ['nullable', 'regex:/^(forever|1h|24h|7d|events:(10|100|1000))$/'],
        ]);
        $next = $data['status'] === 'resolved_next';
        $status = $next ? 'resolved' : $data['status'];
        $snooze = $status === 'ignored' ? ($data['snooze'] ?? 'forever') : null;

        $issue->update([
            'status' => $status,
            'resolved_at' => $status === 'resolved' ? now() : null,
            // the release running now keeps throwing it until the fix is deployed
            'resolved_in_release' => $next ? (config('laracheck.release') ?: $issue->last_release) : null,
            'is_regression' => $status === 'unresolved' ? $issue->is_regression : false,
            'snooze_until' => match ($snooze) {
                '1h' => now()->addHour(), '24h' => now()->addDay(), '7d' => now()->addWeek(), default => null,
            },
            'snooze_until_events' => $snooze && str_starts_with($snooze, 'events:') ? $issue->events_count + (int) substr($snooze, 7) : null,
        ]);
        IssueActivity::log($issue, 'status', $data['status'].($snooze && $snooze !== 'forever' ? " ({$snooze})" : ''), self::author($request));

        return back()->with('status', I18n::t('Status changed.'));
    }

    public function assign(Request $request, Issue $issue): RedirectResponse
    {
        $assignee = $request->validate(['assignee' => 'nullable|string|max:255'])['assignee'] ?? null;
        $assignee = $assignee === null || trim($assignee) === '' ? null : trim($assignee);

        $issue->update(['assignee' => $assignee]);
        IssueActivity::log($issue, 'assign', $assignee, self::author($request));

        return back()->with('status', $assignee ? I18n::t('Assigned to :name.', ['name' => $assignee]) : I18n::t('Nobody is assigned now.'));
    }

    public function comment(Request $request, Issue $issue): RedirectResponse
    {
        $body = $request->validate(['body' => 'required|string|max:5000'])['body'];

        IssueActivity::log($issue, 'comment', trim($body), self::author($request));

        return redirect(route('laracheck.issues.show', $issue).'#activity');
    }

    public function link(Request $request, Issue $issue): RedirectResponse
    {
        $url = $request->validate(['external_url' => 'nullable|url:http,https|max:500'])['external_url'] ?? null;

        $issue->update(['external_url' => $url]);
        IssueActivity::log($issue, 'link', $url, self::author($request));

        return back()->with('status', I18n::t('Link saved.'));
    }

    /** Who did it: the logged-in user's e-mail or name ("local" on an open local dashboard). */
    public static function author(Request $request): string
    {
        $user = $request->user();

        return (string) ($user?->email ?? $user?->name ?? 'local');
    }

    public function destroy(Issue $issue): RedirectResponse
    {
        $issue->events()->delete(); // also where the database does not enforce foreign keys
        $issue->delete();

        return redirect()->route('laracheck.issues.index')->with('status', I18n::t('Issue deleted.'));
    }

    /** "New issue" on GitHub with the details filled in (no token needed: the user submits it). */
    private static function githubUrl(Issue $issue, $event): ?string
    {
        $repository = (string) config('laracheck.github_repository');
        if (! preg_match('#^[\w.-]+/[\w.-]+$#', $repository)) {
            return null;
        }

        $frames = collect($event?->payload['exception']['frames'] ?? [])->where('in_app', true)->take(5)
            ->map(fn ($f) => '- `'.($f['file'] ?? '?').':'.($f['line'] ?? '?').'` '.(isset($f['class']) ? $f['class'].'::' : '').($f['function'] ?? ''))
            ->implode("\n");

        $body = implode("\n\n", array_filter([
            '**'.$issue->exception_class.'**: '.$issue->message,
            $issue->file ? '`'.$issue->file.':'.$issue->line.'`' : null,
            $frames ? "Stack trace (app frames):\n".$frames : null,
            I18n::t('Events: :count, first seen :first, last seen :last.', [
                'count' => $issue->events_count, 'first' => $issue->first_seen_at?->toDateTimeString(), 'last' => $issue->last_seen_at?->toDateTimeString(),
            ]),
            'laracheck: '.route('laracheck.issues.show', $issue),
        ]));

        return 'https://github.com/'.$repository.'/issues/new?'.http_build_query([
            'title' => mb_substr(class_basename($issue->exception_class).': '.$issue->message, 0, 200),
            'body' => mb_substr($body, 0, 6000),
        ]);
    }
}
