<?php

namespace Phpguard\Laracheck\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Phpguard\Laracheck\Models\RequestEvent;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Support\Period;
use Phpguard\Laracheck\Support\Stats;

class RequestController extends Controller
{
    private const SORTS = ['total', 'p95', 'avg_ms', 'server_errors'];

    public function index(Request $request): View
    {
        $period = Period::fromRequest($request);
        $sort = in_array($request->query('sort'), self::SORTS, true) ? $request->query('sort') : 'total';
        $search = trim((string) $request->query('q'));
        $scope = fn () => Db::table('request_events')->where('occurred_at', '>=', $period->since);

        $routes = Db::search($scope(), ['route', 'method'], $search)
            ->selectRaw('method, route, count(*) as total, avg(duration_ms) as avg_ms, max(duration_ms) as max_ms, '
                .Stats::percentileSql('duration_ms', 0.95).' as p95, '
                .'sum(case when status_code >= 500 then 1 else 0 end) as server_errors, '
                .'sum(case when status_code >= 400 and status_code < 500 then 1 else 0 end) as client_errors')
            ->groupBy('method', 'route')
            ->orderByDesc($sort)
            ->limit(200)
            ->get();

        return view('laracheck::requests.index', [
            'period' => $period,
            'sort' => $sort,
            'search' => $search,
            'routes' => $routes,
            'series' => Stats::series($scope(), $period),
            'errorSeries' => Stats::series($scope()->where('status_code', '>=', 500), $period),
            'p95Series' => Stats::series($scope(), $period, aggregate: Stats::percentileSql('duration_ms', 0.95)),
        ]);
    }

    public function route(Request $request): View
    {
        $period = Period::fromRequest($request);
        $method = (string) $request->query('method');
        $route = $request->query('route');
        $search = trim((string) $request->query('q'));
        $scope = fn () => Db::table('request_events')
            ->where('occurred_at', '>=', $period->since)->where('method', $method)
            ->when($route === null || $route === '', fn ($q) => $q->whereNull('route'), fn ($q) => $q->where('route', $route));

        return view('laracheck::requests.route', [
            'period' => $period,
            'method' => $method,
            'route' => $route,
            'search' => $search,
            'slowest' => Db::search($scope(), ['url', 'user_id', 'ip'], $search)->orderByDesc('duration_ms')->limit(50)->get(),
            'statuses' => $scope()->selectRaw('status_code, count(*) as c')->groupBy('status_code')->orderBy('status_code')->pluck('c', 'status_code'),
            'p95Series' => Stats::series($scope(), $period, aggregate: Stats::percentileSql('duration_ms', 0.95)),
            'series' => Stats::series($scope(), $period),
        ]);
    }

    public function show(RequestEvent $requestEvent): View
    {
        return $this->trace($requestEvent->trace_id);
    }

    /** Everything recorded under one trace id: the request or job, its queries, HTTP calls, exceptions, mail. */
    public function trace(string $traceId): View
    {
        abort_unless(Str::isUuid($traceId), 404);
        $in = fn (string $table) => Db::table($table)->where('trace_id', $traceId);

        $request = $in('request_events')->first();
        $job = $in('job_events')->orderByDesc('occurred_at')->first();
        $task = $in('scheduled_task_events')->first();
        $queries = $in('query_events')->orderBy('occurred_at')->orderBy('id')->get();
        $exceptions = Db::table('issue_events as e')->join(Db::name('issues').' as i', 'i.id', '=', 'e.issue_id')
            ->where('e.trace_id', $traceId)
            ->select('e.id', 'e.issue_id', 'e.occurred_at', 'i.exception_class', 'i.message')
            ->get();

        $logs = $in('logs')->orderBy('occurred_at')->orderBy('id')->limit(500)->get();

        abort_if(! $request && ! $job && ! $task && $queries->isEmpty() && $exceptions->isEmpty() && $logs->isEmpty(), 404);

        $sessionId = $request?->session_id ?? Db::table('browser_page_views')->where('trace_id', $traceId)->value('session_id');

        $threshold = config('laracheck.n_plus_one_threshold');
        $repeated = $queries->groupBy('sql_hash')->filter(fn ($g) => $g->count() >= $threshold)->map->count();

        return view('laracheck::requests.trace', [
            'traceId' => $traceId,
            'request' => $request,
            'job' => $job,
            'task' => $task,
            'queries' => $queries,
            'repeated' => $repeated,
            'outgoing' => $in('outgoing_request_events')->orderBy('occurred_at')->get(),
            'notifications' => $in('notification_events')->orderBy('occurred_at')->get(),
            'exceptions' => $exceptions,
            'logs' => $logs,
            'session' => $sessionId ? Db::table('browser_sessions')->where('id', $sessionId)->first() : null,
        ]);
    }
}
