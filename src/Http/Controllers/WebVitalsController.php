<?php

namespace Phpguard\Laracheck\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Support\Period;
use Phpguard\Laracheck\Support\Stats;

/** Core Web Vitals from real visits (browser SDK), at the 75th percentile like Google reports them. */
class WebVitalsController extends Controller
{
    /** [good up to, poor from] per metric, from web.dev */
    public const THRESHOLDS = [
        'lcp' => [2500, 4000], 'inp' => [200, 500], 'cls' => [0.1, 0.25], 'fcp' => [1800, 3000], 'ttfb' => [800, 1800],
    ];

    public function index(Request $request): View
    {
        $period = Period::fromRequest($request);
        $search = trim((string) $request->query('q'));
        $device = in_array($request->query('device'), ['mobile', 'desktop'], true) ? $request->query('device') : null;
        $scope = fn () => Db::search(Db::table('web_vitals')->where('occurred_at', '>=', $period->since), ['path', 'url'], $search)
            ->when($device, fn ($q) => $q->where('device', $device));

        $p75 = fn (string $metric) => Stats::percentileSql($metric, 0.75)." as {$metric}";
        $metrics = array_keys(self::THRESHOLDS);

        $overall = $scope()->selectRaw('count(*) as views, '.implode(', ', array_map($p75, $metrics)))->first();
        $pages = $scope()->select('path')->selectRaw('count(*) as views, '.implode(', ', array_map($p75, $metrics)))
            ->groupBy('path')->orderByDesc('views')->limit(100)->get();

        return view('laracheck::vitals', [
            'period' => $period,
            'search' => $search,
            'device' => $device,
            'overall' => $overall,
            'pages' => $pages,
            'series' => Stats::series($scope()->whereNotNull('lcp'), $period, aggregate: Stats::percentileSql('lcp', 0.75)),
        ]);
    }

    /** good | warning | critical for a value of a metric */
    public static function rating(string $metric, mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        [$good, $poor] = self::THRESHOLDS[$metric];

        return $value <= $good ? 'good' : ($value < $poor ? 'warning' : 'critical');
    }
}
