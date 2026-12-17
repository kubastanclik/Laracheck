<?php

namespace Phpguard\Laracheck\Http\Controllers;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Support\Period;
use Phpguard\Laracheck\Support\Stats;

/**
 * SQL: N+1 candidates, slow queries and all queries. The overview shows the top 10 of each,
 * /queries/{n-plus-one|slow|all} the full, searchable, paginated lists.
 */
class QueryController extends Controller
{
    public const KINDS = ['n-plus-one', 'slow', 'all'];

    private const SORTS = [
        'all' => ['total_ms', 'total', 'avg_ms', 'p95', 'max_ms'],
        'slow' => ['max_ms', 'slow_count', 'avg_ms'],
        'n-plus-one' => ['traces', 'max_repeats'],
    ];

    private const PREVIEW = 10;

    private const PER_PAGE = 30;

    public function index(Request $request): View
    {
        $period = Period::fromRequest($request);
        $search = trim((string) $request->query('q'));

        $sections = [];
        foreach (self::KINDS as $kind) {
            $sections[$kind] = [
                'rows' => $this->listing($kind, $period, $search, self::SORTS[$kind][0])->limit(self::PREVIEW)->get(),
                'total' => $this->count($kind, $period, $search),
            ];
        }

        return view('laracheck::queries.index', [
            'period' => $period,
            'search' => $search,
            'sections' => $sections,
            'preview' => self::PREVIEW,
        ]);
    }

    public function list(Request $request, string $kind): View
    {
        abort_unless(in_array($kind, self::KINDS, true), 404);
        $period = Period::fromRequest($request);
        $search = trim((string) $request->query('q'));
        $sort = in_array($request->query('sort'), self::SORTS[$kind], true) ? $request->query('sort') : self::SORTS[$kind][0];

        $rows = $this->listing($kind, $period, $search, $sort)
            ->paginate(self::PER_PAGE, total: $this->count($kind, $period, $search))
            ->withQueryString();

        return view('laracheck::queries.list', compact('kind', 'period', 'search', 'sort', 'rows'));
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

    private function scope(Period $period, string $search): Builder
    {
        return Db::search(Db::table('query_events')->where('occurred_at', '>=', $period->since), ['statement'], $search);
    }

    private function listing(string $kind, Period $period, string $search, string $sort): Builder
    {
        return match ($kind) {
            // The same statement executed many times within a single request/job.
            'n-plus-one' => Db::connection()->query()->fromSub($this->perTrace($period, $search), 'r')
                ->selectRaw('sql_hash, count(*) as traces, max(repeats) as max_repeats, min(trace_id) as example_trace, '
                    .'min(statement) as statement, min(location) as location')
                ->groupBy('sql_hash')->orderByDesc($sort)->orderBy('sql_hash'),

            'slow' => $this->scope($period, $search)->where('duration_ms', '>=', $this->slowThreshold())
                ->selectRaw('sql_hash, min(statement) as statement, min(location) as location, count(*) as slow_count, '
                    .'avg(duration_ms) as avg_ms, max(duration_ms) as max_ms')
                ->groupBy('sql_hash')->orderByDesc($sort)->orderBy('sql_hash'),

            default => $this->scope($period, $search)
                ->selectRaw('sql_hash, min(statement) as statement, min(connection) as connection_name, min(location) as location, count(*) as total, '
                    .'sum(duration_ms) as total_ms, avg(duration_ms) as avg_ms, max(duration_ms) as max_ms, '
                    .Stats::percentileSql('duration_ms', 0.95).' as p95')
                ->groupBy('sql_hash')->orderByDesc($sort)->orderBy('sql_hash'),
        };
    }

    /** Number of distinct statements in a listing (cheap: no aggregates beyond the grouping). */
    private function count(string $kind, Period $period, string $search): int
    {
        return match ($kind) {
            'n-plus-one' => Db::connection()->query()->fromSub($this->perTrace($period, $search), 'r')->distinct()->count('sql_hash'),
            'slow' => $this->scope($period, $search)->where('duration_ms', '>=', $this->slowThreshold())->distinct()->count('sql_hash'),
            default => $this->scope($period, $search)->distinct()->count('sql_hash'),
        };
    }

    private function perTrace(Period $period, string $search): Builder
    {
        return $this->scope($period, $search)
            ->selectRaw('sql_hash, trace_id, count(*) as repeats, min(statement) as statement, min(location) as location')
            ->groupBy('sql_hash', 'trace_id')
            ->havingRaw('count(*) >= ?', [(int) config('laracheck.n_plus_one_threshold', 5)]);
    }

    private function slowThreshold(): float
    {
        return (float) config('laracheck.slow_query_ms', 100);
    }
}
