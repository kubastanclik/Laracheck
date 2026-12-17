<?php

namespace Phpguard\Laracheck\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Phpguard\Laracheck\Recorder;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Support\Period;
use Phpguard\Laracheck\Support\Stats;

/** Application logs (Log::info(...) and friends), linked to the request or job that wrote them. */
class LogController extends Controller
{
    public function index(Request $request): View
    {
        $period = Period::fromRequest($request);
        $search = trim((string) $request->query('q'));
        $level = in_array($request->query('level'), Recorder::LOG_LEVELS, true) ? $request->query('level') : null;
        $levels = $level ? array_slice(Recorder::LOG_LEVELS, array_search($level, Recorder::LOG_LEVELS, true)) : null;

        $scope = fn () => Db::search(Db::table('logs')->where('occurred_at', '>=', $period->since), ['message', 'context'], $search)
            ->when($levels, fn ($q) => $q->whereIn('level', $levels));

        return view('laracheck::logs', [
            'period' => $period,
            'search' => $search,
            'level' => $level,
            'logs' => $scope()->orderByDesc('occurred_at')->orderByDesc('id')->paginate(50)->withQueryString(),
            'counts' => Db::table('logs')->where('occurred_at', '>=', $period->since)->selectRaw('level, count(*) as c')->groupBy('level')->pluck('c', 'level'),
            'series' => Stats::series($scope()->whereIn('level', ['warning', 'error', 'critical', 'alert', 'emergency']), $period),
        ]);
    }
}
