<?php

namespace Phpguard\Laracheck\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Phpguard\Laracheck\Models\Issue;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Support\Stats;

/** Deploys, what each one brought (new issues, regressions) and how it changed errors and response times. */
class ReleaseController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));
        $deploys = Db::search(Db::table('deploys'), ['release', 'environment', 'notes'], $search)
            ->orderByDesc('deployed_at')->paginate(30)->withQueryString();

        $releases = $deploys->pluck('release')->unique()->values()->all();
        $newIssues = Issue::whereIn('first_release', $releases)->selectRaw('first_release, count(*) as c')->groupBy('first_release')->pluck('c', 'first_release');
        $events = Db::table('issue_events')->whereIn('release', $releases)->select('release')->selectRaw('count(*) as c')->groupBy('release')->pluck('c', 'release'); // "release" is reserved in MySQL: let the builder quote it

        return view('laracheck::releases.index', compact('deploys', 'newIssues', 'events', 'search'));
    }

    public function show(int $id): View
    {
        $deploy = Db::table('deploys')->find($id);
        abort_unless($deploy, 404);

        $at = CarbonImmutable::parse($deploy->deployed_at);
        $next = Db::table('deploys')->where('deployed_at', '>', $deploy->deployed_at)->orderBy('deployed_at')->first();
        $previous = Db::table('deploys')->where('deployed_at', '<', $deploy->deployed_at)->orderByDesc('deployed_at')->first();

        // after: until the next deploy (at most 24 h); before: a window of the same length
        $end = $next ? CarbonImmutable::parse($next->deployed_at) : CarbonImmutable::now();
        $end = $end->min($at->addDay());
        $length = max(60, $end->getTimestamp() - $at->getTimestamp());
        $before = $at->subSeconds($length);

        return view('laracheck::releases.show', [
            'deploy' => $deploy,
            'next' => $next,
            'previous' => $previous,
            'windowMinutes' => (int) round($length / 60),
            'after' => $this->stats($at, $end),
            'before' => $this->stats($before, $at),
            'newIssues' => Issue::where('first_release', $deploy->release)->orderByDesc('events_count')->limit(30)->get(),
            'regressions' => Issue::where('is_regression', true)->where('last_release', $deploy->release)
                ->where('first_release', '!=', $deploy->release)->orderByDesc('last_seen_at')->limit(30)->get(),
        ]);
    }

    private function stats(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $range = fn (string $table) => Db::table($table)->where('occurred_at', '>=', $from->format('Y-m-d H:i:s.v'))->where('occurred_at', '<', $to->format('Y-m-d H:i:s.v'));
        $requests = $range('request_events')->selectRaw('count(*) as total, sum(case when status_code >= 500 then 1 else 0 end) as failed')->first();

        return [
            'requests' => (int) $requests->total,
            'p95' => $range('request_events')->value(Stats::percentile('duration_ms', 0.95)),
            'error_rate' => $requests->total ? round(100 * (int) $requests->failed / (int) $requests->total, 1) : null,
            'exceptions' => $range('issue_events')->count(),
            'failed_jobs' => $range('job_events')->where('status', 'failed')->count(),
        ];
    }
}
