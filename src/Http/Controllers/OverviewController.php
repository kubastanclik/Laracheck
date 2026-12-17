<?php

namespace Phpguard\Laracheck\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Phpguard\Laracheck\Models\Issue;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Support\Period;
use Phpguard\Laracheck\Support\Stats;

class OverviewController extends Controller
{
    public function __invoke(Request $request): View
    {
        if (! Db::installed()) {
            return view('laracheck::install');
        }

        $period = Period::fromRequest($request);
        $scope = fn (string $table) => Db::table($table)->where('occurred_at', '>=', $period->since);

        $requests = $scope('request_events')
            ->selectRaw('count(*) as total, avg(duration_ms) as avg_ms, sum(case when status_code >= 500 then 1 else 0 end) as server_errors')
            ->first();

        return view('laracheck::overview', [
            'period' => $period,
            'stats' => [
                'requests' => (int) $requests->total,
                'avg_ms' => $requests->avg_ms,
                'p95_ms' => $scope('request_events')->value(Stats::percentile('duration_ms', 0.95)),
                'server_errors' => (int) $requests->server_errors,
                'exceptions' => $scope('issue_events')->count(),
                'failed_jobs' => $scope('job_events')->where('status', 'failed')->count(),
                'failed_tasks' => $scope('scheduled_task_events')->where('status', 'failed')->count(),
                'sessions' => Db::table('browser_sessions')->where('last_seen_at', '>=', $period->since)->count(),
                'frontend_errors' => Db::table('issue_events')->whereNotNull('session_id')->where('occurred_at', '>=', $period->since)
                    ->whereIn('issue_id', Issue::where('platform', 'javascript')->select('id'))->count(),
            ],
            'requestSeries' => Stats::series($scope('request_events'), $period),
            'exceptionSeries' => Stats::series($scope('issue_events'), $period),
            'durationSeries' => Stats::series($scope('request_events'), $period, aggregate: Stats::percentileSql('duration_ms', 0.95)),
            'issues' => Issue::where('status', 'unresolved')->where('last_seen_at', '>=', $period->since)
                ->orderByDesc('last_seen_at')->limit(8)->get(),
            'slowRoutes' => $scope('request_events')
                ->selectRaw('method, route, count(*) as total, '.Stats::percentileSql('duration_ms', 0.95).' as p95')
                ->groupBy('method', 'route')->orderByDesc('p95')->limit(8)->get(),
        ]);
    }
}
