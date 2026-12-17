<?php

namespace Phpguard\Laracheck\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Phpguard\Laracheck\Models\Issue;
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

        $issues = $filtered()->where('status', $status)->orderByDesc('last_seen_at')->paginate(30)->withQueryString();
        $counts = $filtered()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

        return view('laracheck::issues.index', compact('issues', 'status', 'counts', 'search', 'platform'));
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
            'session' => $event?->session_id ? Db::table('browser_sessions')->where('id', $event->session_id)->first() : null,
            'hasTrace' => $event?->trace_id && (Db::table('request_events')->where('trace_id', $event->trace_id)->exists()
                || Db::table('job_events')->where('trace_id', $event->trace_id)->exists()),
        ]);
    }

    public function update(Request $request, Issue $issue): RedirectResponse
    {
        $status = $request->validate(['status' => ['required', Rule::in(Issue::STATUSES)]])['status'];

        $issue->update([
            'status' => $status,
            'resolved_at' => $status === 'resolved' ? now() : null,
            'is_regression' => $status === 'unresolved' ? $issue->is_regression : false,
        ]);

        return back()->with('status', I18n::t('Status changed.'));
    }

    public function destroy(Issue $issue): RedirectResponse
    {
        $issue->events()->delete(); // also where the database does not enforce foreign keys
        $issue->delete();

        return redirect()->route('laracheck.issues.index')->with('status', I18n::t('Issue deleted.'));
    }
}
