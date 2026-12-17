<?php

namespace Phpguard\Laracheck\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Phpguard\Laracheck\Scheduling\ScheduleMonitor;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Support\Period;
use Phpguard\Laracheck\Support\Stats;

/** Jobs, scheduled tasks, outgoing HTTP and mail/notifications. */
class MonitoringController extends Controller
{
    public function jobs(Request $request): View
    {
        $period = Period::fromRequest($request);
        $search = trim((string) $request->query('q'));
        $scope = fn () => Db::table('job_events')->where('occurred_at', '>=', $period->since);

        return view('laracheck::monitoring.jobs', [
            'period' => $period,
            'search' => $search,
            'jobs' => Db::search($scope(), ['job', 'queue'], $search)->selectRaw("job, count(*) as total,
                    sum(case when status = 'processed' then 1 else 0 end) as processed,
                    sum(case when status = 'failed' then 1 else 0 end) as failed,
                    sum(case when status = 'released' then 1 else 0 end) as released,
                    avg(duration_ms) as avg_ms, ".Stats::percentileSql('duration_ms', 0.95).' as p95')
                ->groupBy('job')->orderByDesc('total')->get(),
            'failures' => Db::search($scope(), ['job', 'queue', 'exception'], $search)->where('status', 'failed')->orderByDesc('occurred_at')->limit(50)->get(),
            'series' => Stats::series($scope(), $period),
            'failedSeries' => Stats::series($scope()->where('status', 'failed'), $period),
        ]);
    }

    public function scheduled(Request $request, ScheduleMonitor $monitor): View
    {
        $period = Period::fromRequest($request);
        $search = trim((string) $request->query('q'));
        $scope = fn () => Db::search(Db::table('scheduled_task_events')->where('occurred_at', '>=', $period->since), ['task', 'expression'], $search);

        $tasks = $scope()->selectRaw("task, min(expression) as expression, count(*) as runs,
                sum(case when status = 'failed' then 1 else 0 end) as failed,
                sum(case when status = 'skipped' then 1 else 0 end) as skipped,
                sum(case when status = 'missed' then 1 else 0 end) as missed,
                avg(duration_ms) as avg_ms, max(occurred_at) as last_run_at")
            ->groupBy('task')->orderBy('task')->get();

        $lastStatus = $scope()->whereIn('id', $scope()->selectRaw('max(id)')->groupBy('task'))->pluck('status', 'task');

        return view('laracheck::monitoring.scheduled', [
            'period' => $period,
            'search' => $search,
            'tasks' => $tasks,
            'schedule' => collect($monitor->snapshot()['tasks'] ?? [])
                ->filter(fn ($t) => $search === '' || str_contains(mb_strtolower($t['task'].' '.$t['expression']), mb_strtolower($search)))->values(),
            'heartbeat' => $monitor->secondsSinceHeartbeat(),
            'schedulerDown' => $monitor->isDown(),
            'lastStatus' => $lastStatus,
            'recent' => $scope()->orderByDesc('occurred_at')->limit(50)->get(),
        ]);
    }

    public function outgoing(Request $request): View
    {
        $period = Period::fromRequest($request);
        $search = trim((string) $request->query('q'));
        $scope = fn () => Db::table('outgoing_request_events')->where('occurred_at', '>=', $period->since);
        $filtered = fn () => Db::search($scope(), ['host', 'url'], $search);

        return view('laracheck::monitoring.outgoing', [
            'period' => $period,
            'search' => $search,
            'hosts' => $filtered()->selectRaw('host, count(*) as total, sum(case when failed or status_code >= 400 then 1 else 0 end) as failed, '
                    .'avg(duration_ms) as avg_ms, '.Stats::percentileSql('duration_ms', 0.95).' as p95')
                ->groupBy('host')->orderByDesc('total')->get(),
            'slowest' => $filtered()->orderByDesc('duration_ms')->limit(30)->get(),
            'series' => Stats::series($scope(), $period),
        ]);
    }

    public function notifications(Request $request): View
    {
        $period = Period::fromRequest($request);
        $search = trim((string) $request->query('q'));
        $scope = fn () => Db::table('notification_events')->where('occurred_at', '>=', $period->since);

        return view('laracheck::monitoring.notifications', [
            'period' => $period,
            'search' => $search,
            'items' => Db::search($scope(), ['name', 'channel', 'kind'], $search)->selectRaw('kind, name, channel, count(*) as total, sum(case when failed then 1 else 0 end) as failed, max(occurred_at) as last_at')
                ->groupBy('kind', 'name', 'channel')->orderByDesc('total')->get(),
            'series' => Stats::series($scope(), $period),
        ]);
    }
}
