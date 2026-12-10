<?php

namespace Phpguard\Laracheck\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Support\Period;
use Phpguard\Laracheck\Support\Stats;

class QueryController extends Controller
{
    private const SORTS = ['total_ms', 'total', 'p95', 'max_ms'];

    public function index(Request $request): View
    {
        $period = Period::fromRequest($request);
        $sort = in_array($request->query('sort'), self::SORTS, true) ? $request->query('sort') : 'total_ms';
        $scope = fn () => Db::table('query_events')->where('occurred_at', '>=', $period->since);

        $queries = $scope()
            ->selectRaw('sql_hash, min(statement) as statement, min(connection) as connection_name, count(*) as total, sum(duration_ms) as total_ms, '
                .'avg(duration_ms) as avg_ms, max(duration_ms) as max_ms, '.Stats::percentileSql('duration_ms', 0.95).' as p95')
            ->groupBy('sql_hash')->orderByDesc($sort)->limit(100)->get();

        // N+1: the same statement executed many times within a single request/job.
        $perTrace = $scope()->selectRaw('sql_hash, trace_id, count(*) as repeats')
            ->groupBy('sql_hash', 'trace_id')->havingRaw('count(*) >= ?', [config('laracheck.n_plus_one_threshold')]);

        $nPlusOne = Db::connection()->query()->fromSub($perTrace, 'r')
            ->selectRaw('sql_hash, count(*) as traces, max(repeats) as max_repeats, min(trace_id) as example_trace')
            ->groupBy('sql_hash')->orderByDesc('traces')->limit(50)->get();

        $sql = $scope()->whereIn('sql_hash', $nPlusOne->pluck('sql_hash'))->groupBy('sql_hash')
            ->selectRaw('sql_hash, min(statement) as statement, min(location) as location')->get()->keyBy('sql_hash');

        return view('laracheck::queries.index', compact('period', 'sort', 'queries', 'nPlusOne', 'sql'));
    }

    public function show(Request $request, string $hash): View
    {
        $period = Period::fromRequest($request);
        $scope = fn () => Db::table('query_events')->where('sql_hash', $hash)->where('occurred_at', '>=', $period->since);
        $sample = Db::table('query_events')->where('sql_hash', $hash)->first();
        abort_unless($sample, 404);

        return view('laracheck::queries.show', [
            'period' => $period,
            'sample' => $sample,
            'slowest' => $scope()->orderByDesc('duration_ms')->limit(50)->get(),
            'locations' => $scope()->selectRaw('location, count(*) as total, avg(duration_ms) as avg_ms')->groupBy('location')->orderByDesc('total')->limit(20)->get(),
            'series' => Stats::series($scope(), $period),
        ]);
    }
}
