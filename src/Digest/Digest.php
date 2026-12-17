<?php

namespace Phpguard\Laracheck\Digest;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Phpguard\Laracheck\Models\Issue;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Support\Stats;

/** The numbers of the weekly summary: the last N days compared with the N days before. */
class Digest
{
    public function build(int $days = 7): array
    {
        $to = CarbonImmutable::now();
        $from = $to->subDays($days);
        $before = $from->subDays($days);

        $now = $this->period($from, $to);
        $previous = $this->period($before, $from);
        $in = fn (string $table) => $this->range($table, $from, $to);

        return [
            'days' => $days,
            'from' => $from,
            'to' => $to,
            'now' => $now,
            'previous' => $previous,
            'new_issues' => Issue::where('first_seen_at', '>=', $from)->orderByDesc('events_count')->limit(5)->get(),
            'new_issues_count' => Issue::where('first_seen_at', '>=', $from)->count(),
            'regressions' => Issue::where('is_regression', true)->where('status', 'unresolved')->where('last_seen_at', '>=', $from)->count(),
            'unresolved' => Issue::where('status', 'unresolved')->count(),
            'top_issues' => Issue::whereIn('id', $in('issue_events')->select('issue_id'))->orderByDesc('last_seen_at')->limit(5)->get()
                ->map(fn (Issue $i) => $i->setAttribute('week_events', $in('issue_events')->where('issue_id', $i->id)->count()))
                ->sortByDesc('week_events')->values(),
            'slow_routes' => $in('request_events')->select('method', 'route')
                ->selectRaw('count(*) as total, '.Stats::percentileSql('duration_ms', 0.95).' as p95')
                ->groupBy('method', 'route')->orderByDesc('p95')->limit(5)->get(),
            'deploys' => Db::table('deploys')->where('deployed_at', '>=', $from)->orderBy('deployed_at')->get(['release', 'deployed_at']),
        ];
    }

    private function period(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $in = fn (string $table) => $this->range($table, $from, $to);
        $requests = $in('request_events')->selectRaw('count(*) as total, sum(case when status_code >= 500 then 1 else 0 end) as failed')->first();

        return [
            'requests' => (int) $requests->total,
            'p95' => $in('request_events')->value(Stats::percentile('duration_ms', 0.95)),
            'error_rate' => $requests->total ? round(100 * (int) $requests->failed / (int) $requests->total, 1) : null,
            'errors' => $in('issue_events')->count(),
            'frontend_errors' => $in('issue_events')->whereIn('issue_id', Issue::where('platform', 'javascript')->select('id'))->count(),
            'failed_jobs' => $in('job_events')->where('status', 'failed')->count(),
            'failed_tasks' => $in('scheduled_task_events')->whereIn('status', ['failed', 'missed'])->count(),
            'sessions' => Db::table('browser_sessions')->where('started_at', '>=', $from->format('Y-m-d H:i:s'))->where('started_at', '<', $to->format('Y-m-d H:i:s'))->count(),
            'lcp' => $in('web_vitals')->value(Stats::percentile('lcp', 0.75)),
        ];
    }

    private function range(string $table, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return Db::table($table)->where('occurred_at', '>=', $from->format('Y-m-d H:i:s.v'))->where('occurred_at', '<', $to->format('Y-m-d H:i:s.v'));
    }

    /** "+12%" / "-30%" against the previous period (null when there is nothing to compare). */
    public static function change(float|int|null $now, float|int|null $previous): ?string
    {
        if ($now === null || $previous === null || (float) $previous == 0.0) {
            return null;
        }
        $change = (int) round(((float) $now - (float) $previous) / (float) $previous * 100);

        return ($change > 0 ? '+' : '').$change.'%';
    }
}
