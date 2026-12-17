<?php

namespace Phpguard\Laracheck\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Phpguard\Laracheck\Models\Issue;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Support\I18n;
use Phpguard\Laracheck\Support\Navigation;

/** The command palette (Ctrl/Cmd + K): pages, issues, routes, queries, jobs... in one list. */
class SearchController extends Controller
{
    private const PER_GROUP = 5;

    public function __invoke(Request $request): JsonResponse
    {
        $q = trim(mb_substr((string) $request->query('q'), 0, 200));
        $results = [];

        if (Str::isUuid($q)) {
            $results = $this->byId(strtolower($q));
        }

        $results = [...$results, ...$this->pages($q)];

        if (mb_strlen($q) >= 2 && Db::installed()) {
            $since = now()->subDays(max(1, (int) config('laracheck.retention_days', 14)));
            $results = [
                ...$results,
                ...$this->issues($q),
                ...$this->sessions($q, $since),
                ...$this->routes($q, $since),
                ...$this->queries($q, $since),
                ...$this->jobs($q, $since),
                ...$this->tasks($q, $since),
                ...$this->hosts($q, $since),
            ];
        }

        return response()->json(['results' => $results]);
    }

    private function byId(string $id): array
    {
        $out = [];
        foreach (['request_events', 'job_events', 'scheduled_task_events', 'issue_events', 'query_events'] as $table) {
            if (Db::table($table)->where('trace_id', $id)->exists()) {
                $out[] = $this->item(I18n::t('Trace'), I18n::t('Open trace'), $id, route('laracheck.traces.show', $id));
                break;
            }
        }
        if (Db::table('browser_sessions')->where('id', $id)->exists()) {
            $out[] = $this->item(I18n::t('Sessions'), I18n::t('Open session'), $id, route('laracheck.sessions.show', $id));
        }

        return $out;
    }

    private function pages(string $q): array
    {
        $needle = mb_strtolower($q);
        $out = [];
        foreach (Navigation::items() as $item) {
            $label = Navigation::label($item);
            $haystack = mb_strtolower($label.' '.$item['label'].' '.$item['keywords']);
            if ($needle === '' || str_contains($haystack, $needle)) {
                $out[] = $this->item(I18n::t('Pages'), $label, null, route($item['route']), $item['icon']);
            }
        }

        return $needle === '' ? $out : array_slice($out, 0, self::PER_GROUP);
    }

    private function issues(string $q): array
    {
        return Db::search(Issue::query(), ['exception_class', 'message'], $q)
            ->orderByRaw("case when status = 'unresolved' then 0 else 1 end")->orderByDesc('last_seen_at')
            ->limit(self::PER_GROUP)->get()
            ->map(fn (Issue $i) => $this->item(I18n::t('Issues'), $i->exception_class, Str::limit($i->message, 120), route('laracheck.issues.show', $i)))
            ->all();
    }

    private function sessions(string $q, $since): array
    {
        return Db::search(Db::table('browser_sessions')->where('last_seen_at', '>=', $since), ['id', 'entry_url', 'user_id'], $q)
            ->orderByDesc('last_seen_at')->limit(self::PER_GROUP)->get()
            ->map(fn ($s) => $this->item(I18n::t('Sessions'), $s->entry_url, $s->user_id ? I18n::t('User').' '.$s->user_id : $s->id, route('laracheck.sessions.show', $s->id)))
            ->all();
    }

    private function routes(string $q, $since): array
    {
        return Db::search(Db::table('request_events')->where('occurred_at', '>=', $since), ['route', 'method'], $q)
            ->select('method', 'route')->selectRaw('count(*) as total')->groupBy('method', 'route')
            ->orderByDesc('total')->limit(self::PER_GROUP)->get()
            ->map(fn ($r) => $this->item(I18n::t('Requests'), $r->method.' '.($r->route ?? '/'), I18n::choice(':count request|:count requests', (int) $r->total),
                route('laracheck.requests.route', ['method' => $r->method, 'route' => $r->route])))
            ->all();
    }

    private function queries(string $q, $since): array
    {
        return Db::search(Db::table('query_events')->where('occurred_at', '>=', $since), ['statement'], $q)
            ->select('sql_hash')->selectRaw('min(statement) as statement, count(*) as total')->groupBy('sql_hash')
            ->orderByDesc('total')->limit(self::PER_GROUP)->get()
            ->map(fn ($r) => $this->item(I18n::t('Queries'), Str::limit($r->statement, 140), I18n::choice(':count execution|:count executions', (int) $r->total),
                route('laracheck.queries.show', $r->sql_hash)))
            ->all();
    }

    private function jobs(string $q, $since): array
    {
        return Db::search(Db::table('job_events')->where('occurred_at', '>=', $since), ['job'], $q)
            ->select('job')->selectRaw('count(*) as total')->groupBy('job')->orderByDesc('total')->limit(self::PER_GROUP)->get()
            ->map(fn ($r) => $this->item(I18n::t('Jobs'), $r->job, I18n::choice(':count run|:count runs', (int) $r->total), route('laracheck.jobs', ['q' => $r->job])))
            ->all();
    }

    private function tasks(string $q, $since): array
    {
        return Db::search(Db::table('scheduled_task_events')->where('occurred_at', '>=', $since), ['task'], $q)
            ->select('task')->selectRaw('count(*) as total')->groupBy('task')->orderByDesc('total')->limit(self::PER_GROUP)->get()
            ->map(fn ($r) => $this->item(I18n::t('Scheduler'), $r->task, I18n::choice(':count run|:count runs', (int) $r->total), route('laracheck.scheduled', ['q' => $r->task])))
            ->all();
    }

    private function hosts(string $q, $since): array
    {
        return Db::search(Db::table('outgoing_request_events')->where('occurred_at', '>=', $since), ['host'], $q)
            ->select('host')->selectRaw('count(*) as total')->groupBy('host')->orderByDesc('total')->limit(self::PER_GROUP)->get()
            ->map(fn ($r) => $this->item(I18n::t('Outgoing HTTP'), $r->host, I18n::choice(':count call|:count calls', (int) $r->total), route('laracheck.outgoing', ['q' => $r->host])))
            ->all();
    }

    private function item(string $group, string $title, ?string $subtitle, string $url, ?string $icon = null): array
    {
        return array_filter(compact('group', 'title', 'subtitle', 'url', 'icon'), fn ($v) => $v !== null);
    }
}
