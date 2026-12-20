<?php

namespace Phpguard\Laracheck\Http\Controllers;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Phpguard\Laracheck\Security\ConfigChecks;
use Phpguard\Laracheck\Security\Threats;
use Phpguard\Laracheck\Security\ThreatReport;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Support\Period;
use Phpguard\Laracheck\Support\Stats;

/** "Suspicious activity" (beta): predefined threats found in recorded traffic, logins and errors. */
class SecurityController extends Controller
{
    public function __invoke(Request $request): View
    {
        $period = Period::fromRequest($request);
        $threats = Threats::all();
        $threat = array_key_exists((string) $request->query('threat'), $threats) ? (string) $request->query('threat') : null;
        $ip = trim((string) $request->query('ip')) ?: null;

        $findings = (new ThreatReport($period))->findings();

        $catalog = [];
        foreach ($findings as $finding) {
            $catalog[$finding['threat']] = ($catalog[$finding['threat']] ?? 0) + 1;
        }

        $scope = fn () => Db::table('security_events')->where('occurred_at', '>=', $period->since);
        // attack payloads, scanners, failed logins, lockouts and wrong 2FA codes; plain 404s and 403s, successful
        // logins and registrations only count towards findings
        $attacks = fn (Builder $q) => $q->where(fn ($q) => $q
            ->where(fn ($q) => $q->whereNotNull('signature')->whereNotIn('signature', Threats::INFORMATIONAL))
            ->orWhereIn('kind', Threats::ATTACK_KINDS));

        $info = "'".implode("','", Threats::INFORMATIONAL)."'";
        $totals = $scope()->selectRaw("sum(case when signature is not null and signature not in ({$info}) then 1 else 0 end) as attacks, "
            ."sum(case when kind = 'login_failed' then 1 else 0 end) as failed_logins")->first();

        return view('laracheck::security', [
            'period' => $period,
            'threats' => $threats,
            'threat' => $threat,
            'ip' => $ip,
            'findings' => $threat ? array_values(array_filter($findings, fn ($f) => $f['threat'] === $threat)) : $findings,
            'catalog' => $catalog,
            'stats' => [
                'findings' => count($findings),
                'severe' => count(array_filter($findings, fn ($f) => in_array($f['severity'], ['critical', 'high'], true))),
                'attacks' => (int) ($totals->attacks ?? 0),
                'failed_logins' => (int) ($totals->failed_logins ?? 0),
                'ips' => $attacks($scope())->whereNotNull('ip')->distinct()->count('ip'),
            ],
            'series' => Stats::series($attacks($scope()), $period),
            'checks' => ConfigChecks::run(),
            'topIps' => $scope()->whereNotNull('ip')->whereNotIn('kind', ['login', 'registered', 'reset_requested'])
                ->selectRaw("ip, count(*) as total, sum(case when signature is not null and signature not in ({$info}) then 1 else 0 end) as attacks, "
                    ."sum(case when kind = 'login_failed' then 1 else 0 end) as failed_logins, max(occurred_at) as last_seen")
                ->groupBy('ip')->orderByDesc('attacks')->orderByDesc('failed_logins')->orderByDesc('total')->limit(10)->get(),
            'events' => ($ip ? $scope()->where('ip', $ip) : $attacks($scope()))
                ->orderByDesc('occurred_at')->orderByDesc('id')->paginate(25)->withQueryString(),
        ]);
    }
}
