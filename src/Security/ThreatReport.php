<?php

namespace Phpguard\Laracheck\Security;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Phpguard\Laracheck\Models\Issue;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Support\Period;
use Phpguard\Laracheck\Support\Stats;

/**
 * Findings for the "Suspicious activity" page: each one a threat from Threats::all(), who it came
 * from (an IP address, an account, a host the app called, an issue) and how often.
 */
class ThreatReport
{
    /** @var array<string, int> */
    private array $thresholds;

    public function __construct(private Period $period)
    {
        $this->thresholds = array_map('intval', (array) config('laracheck.security.thresholds', [])) + [
            'failed_logins' => 10, 'accounts_per_ip' => 5, 'failed_logins_per_account' => 10,
            'not_found' => 30, 'forbidden' => 10, 'csrf' => 10, 'rate_limited' => 20,
            'automation' => 100, 'takeover_failures' => 5, 'otp_failures' => 5, 'registrations_per_ip' => 5,
            'reset_requests' => 5, 'ips_per_account' => 10, 'card_declines' => 10, 'sms_calls' => 50, 'mails' => 100,
            'requests_per_minute' => 300, 'distinct_objects' => 200, 'server_errors' => 20,
        ];
    }

    /**
     * @return list<array{threat: string, severity: string, subject: string, subject_type: string, count: int, last_seen: string, detail: ?string, samples: list<string>, url: ?string}>
     */
    public function findings(): array
    {
        $findings = [
            ...$this->signatures(),
            ...$this->statuses(),
            ...$this->logins(),
            ...$this->accounts(),
            ...$this->outgoing(),
            ...$this->abuse(),
            ...$this->traffic(),
            ...$this->issues(),
        ];

        usort($findings, fn ($a, $b) => [Threats::severityRank($a['severity']), -$a['count']] <=> [Threats::severityRank($b['severity']), -$b['count']]);

        return $findings;
    }

    private function events(): \Illuminate\Database\Query\Builder
    {
        return Db::table('security_events')->where('occurred_at', '>=', $this->period->since);
    }

    /** Signatures that are critical when the server answered 2xx: the file or the exploit may be real. */
    private const CRITICAL_WHEN_SERVED = ['sensitive_file', 'webshell', 'cve_exploit'];

    /** Attack payloads and scanners per signature and IP address; credentials/sessions in URLs per route. */
    private function signatures(): array
    {
        $base = fn () => $this->events()->where('kind', 'request')->whereNotNull('signature');
        $served = 'sum(case when status_code >= 200 and status_code < 300 then 1 else 0 end) as served';

        $perIp = $base()->whereNotIn('signature', Threats::PER_ROUTE)
            ->selectRaw("signature, ip as subject, count(*) as total, max(occurred_at) as last_seen, {$served}")
            ->groupBy('signature', 'ip')->orderByDesc('total')->limit(300)->get();
        $perRoute = $base()->whereIn('signature', Threats::PER_ROUTE)
            ->selectRaw("signature, coalesce(route, max(url)) as subject, count(*) as total, max(occurred_at) as last_seen, {$served}")
            ->groupBy('signature', 'route')->orderByDesc('total')->limit(100)->get();

        if ($perIp->isEmpty() && $perRoute->isEmpty()) {
            return [];
        }

        // sample URLs from the latest attempts instead of one query per group
        $samples = [];
        $base()->orderByDesc('occurred_at')->limit(1000)->get(['signature', 'ip', 'route', 'url', 'method', 'status_code', 'identifier'])
            ->each(function ($e) use (&$samples) {
                $key = $e->signature.'|'.(in_array($e->signature, Threats::PER_ROUTE, true) ? ($e->route ?? $e->url) : $e->ip);
                if (count($samples[$key] ?? []) < 3) {
                    $samples[$key][] = trim(($e->method ?? '').' '.($e->url ?? '').' → '.($e->status_code ?? '?'))
                        .($e->identifier ? ' · '.$e->identifier : '');
                }
            });

        $threats = Threats::all();
        $findings = [];
        foreach ([...$perIp, ...$perRoute] as $g) {
            if ($g->signature === 'automation' && (int) $g->total < $this->thresholds['automation']) {
                continue;
            }

            $served = (int) $g->served;
            $severity = in_array($g->signature, self::CRITICAL_WHEN_SERVED, true) && $served > 0
                ? 'critical'
                : ($threats[$g->signature]['severity'] ?? 'medium');
            $perRouteFinding = in_array($g->signature, Threats::PER_ROUTE, true);

            $findings[] = $this->finding($g->signature, $severity, $g->subject, $perRouteFinding ? 'route' : 'ip', (int) $g->total, $g->last_seen,
                samples: $samples[$g->signature.'|'.$g->subject] ?? [],
                served: in_array($g->signature, self::CRITICAL_WHEN_SERVED, true) ? $served : 0);
        }

        return $findings;
    }

    /** Lots of 401/403, 404, 419 and 429 responses for one IP address. */
    private function statuses(): array
    {
        $map = [404 => 'enumeration', 401 => 'access_denied', 403 => 'access_denied', 419 => 'csrf', 429 => 'rate_limited'];
        $limits = ['enumeration' => $this->thresholds['not_found'], 'access_denied' => $this->thresholds['forbidden'],
            'csrf' => $this->thresholds['csrf'], 'rate_limited' => $this->thresholds['rate_limited']];

        $rows = $this->events()->where('kind', 'request')->whereNotNull('ip')->whereIn('status_code', array_keys($map))
            ->selectRaw('ip, status_code, count(*) as total, max(occurred_at) as last_seen')
            ->groupBy('ip', 'status_code')
            ->havingRaw('count(*) >= ?', [min($limits)])
            ->get();

        $grouped = [];
        foreach ($rows as $row) {
            $threat = $map[(int) $row->status_code];
            $key = $threat.'|'.$row->ip;
            $grouped[$key] ??= ['threat' => $threat, 'ip' => $row->ip, 'total' => 0, 'last_seen' => $row->last_seen];
            $grouped[$key]['total'] += (int) $row->total;
            $grouped[$key]['last_seen'] = max($grouped[$key]['last_seen'], $row->last_seen);
        }

        $threats = Threats::all();
        $findings = [];
        foreach ($grouped as $g) {
            if ($g['total'] >= $limits[$g['threat']]) {
                $findings[] = $this->finding($g['threat'], $threats[$g['threat']]['severity'], $g['ip'], 'ip', $g['total'], $g['last_seen']);
            }
        }

        return $findings;
    }

    /** Failed logins and lockouts: per IP address and per account. */
    private function logins(): array
    {
        $findings = [];

        $perIp = $this->events()->where('kind', 'login_failed')->whereNotNull('ip')
            ->selectRaw('ip, count(*) as total, count(distinct identifier) as accounts, max(occurred_at) as last_seen')
            ->groupBy('ip')->get();

        foreach ($perIp as $row) {
            if ((int) $row->accounts >= $this->thresholds['accounts_per_ip']) {
                $findings[] = $this->finding('credential_stuffing', 'high', $row->ip, 'ip', (int) $row->total, $row->last_seen,
                    detail: ['accounts' => (int) $row->accounts]);
            } elseif ((int) $row->total >= $this->thresholds['failed_logins']) {
                $findings[] = $this->finding('brute_force', 'high', $row->ip, 'ip', (int) $row->total, $row->last_seen,
                    detail: ['accounts' => (int) $row->accounts]);
            }
        }

        $perAccount = $this->events()->where('kind', 'login_failed')->whereNotNull('identifier')
            ->selectRaw('identifier, count(*) as total, count(distinct ip) as ips, max(occurred_at) as last_seen')
            ->groupBy('identifier')
            ->havingRaw('count(*) >= ?', [$this->thresholds['failed_logins_per_account']])
            ->get();

        foreach ($perAccount as $row) {
            $findings[] = $this->finding('account_targeted', 'medium', $row->identifier, 'account', (int) $row->total, $row->last_seen,
                detail: ['ips' => (int) $row->ips]);
        }

        $lockouts = $this->events()->where('kind', 'lockout')
            ->selectRaw('ip, count(*) as total, max(occurred_at) as last_seen')->groupBy('ip')->get();

        foreach ($lockouts as $row) {
            $findings[] = $this->finding('lockout', 'medium', $row->ip ?? '?', 'ip', (int) $row->total, $row->last_seen);
        }

        return $findings;
    }

    /** Successful logins after failures, wrong 2FA codes, registrations and reset links in bulk. */
    private function accounts(): array
    {
        $findings = [];
        $t = $this->thresholds;

        // account takeover: a login from an IP that failed at least N times before it
        $failing = $this->events()->where('kind', 'login_failed')->whereNotNull('ip')
            ->selectRaw('ip, count(*) as total, min(occurred_at) as first_seen')
            ->groupBy('ip')->havingRaw('count(*) >= ?', [$t['takeover_failures']])->get()->keyBy('ip');

        if ($failing->isNotEmpty()) {
            $logins = $this->events()->where('kind', 'login')->whereIn('ip', $failing->keys()->all())
                ->orderBy('occurred_at')->get(['ip', 'identifier', 'user_id', 'occurred_at']);
            $seen = [];
            foreach ($logins as $login) {
                $failed = $failing[$login->ip];
                if ($login->occurred_at > $failed->first_seen && ! isset($seen[$login->ip])) {
                    $seen[$login->ip] = true;
                    $findings[] = $this->finding('account_takeover', 'critical', $login->identifier ?? ('#'.$login->user_id), 'account',
                        (int) $failed->total, $login->occurred_at, detail: ['ip' => $login->ip],
                        url: route('laracheck.security', ['ip' => $login->ip, 'period' => $this->period->key]).'#events');
                }
            }
        }

        $grouped = fn (string $kind, string $column, int $min) => $this->events()->where('kind', $kind)->whereNotNull($column)
            ->selectRaw("{$column} as subject, count(*) as total, max(occurred_at) as last_seen")
            ->groupBy($column)->havingRaw('count(*) >= ?', [$min])->get();

        foreach ([
            ['otp_brute_force', 'otp_failed', 'ip', 'ip', $t['otp_failures']],
            ['otp_brute_force', 'otp_failed', 'identifier', 'account', $t['otp_failures']],
            ['registration_spam', 'registered', 'ip', 'ip', $t['registrations_per_ip']],
            ['password_reset_abuse', 'reset_requested', 'ip', 'ip', $t['reset_requests']],
            ['password_reset_abuse', 'reset_requested', 'identifier', 'account', $t['reset_requests']],
        ] as [$threat, $kind, $column, $type, $min]) {
            foreach ($grouped($kind, $column, $min) as $row) {
                $findings[] = $this->finding($threat, Threats::all()[$threat]['severity'], $row->subject, $type, (int) $row->total, $row->last_seen);
            }
        }

        return $findings;
    }

    /** Declined payments, SMS and mail volumes compared with the period before. */
    private function abuse(): array
    {
        $findings = [];
        $previous = $this->period->since->subSeconds(CarbonImmutable::now()->diffInSeconds($this->period->since, true));
        $outgoing = fn () => Db::table('outgoing_request_events')->where('occurred_at', '>=', $this->period->since);

        $declines = $outgoing()->where('status_code', '>=', 400)->where('status_code', '<', 500)
            ->selectRaw('host, count(*) as total, max(occurred_at) as last_seen')->groupBy('host')->get();
        foreach ($declines as $row) {
            if (Hosts::isPayment((string) $row->host) && (int) $row->total >= $this->thresholds['card_declines']) {
                $findings[] = $this->finding('card_testing', 'high', $row->host, 'host', (int) $row->total, $row->last_seen,
                    url: route('laracheck.outgoing', ['period' => $this->period->key]));
            }
        }

        $volume = fn ($query, string $column) => $query->selectRaw("{$column} as subject, count(*) as total, max(occurred_at) as last_seen")
            ->groupBy($column)->get()->keyBy('subject');
        $before = fn (string $table) => Db::table($table)->where('occurred_at', '>=', $previous)->where('occurred_at', '<', $this->period->since);

        $sms = $volume($outgoing(), 'host')->filter(fn ($row) => Hosts::isSms((string) $row->subject));
        $smsBefore = $sms->isEmpty() ? collect() : $volume($before('outgoing_request_events')->whereIn('host', $sms->keys()->all()), 'host');
        foreach ($sms as $host => $row) {
            if ((int) $row->total >= $this->thresholds['sms_calls'] && (int) $row->total >= 3 * (int) ($smsBefore[$host]->total ?? 0)) {
                $findings[] = $this->finding('sms_pumping', 'high', $host, 'host', (int) $row->total, $row->last_seen,
                    detail: ['before' => (int) ($smsBefore[$host]->total ?? 0)], url: route('laracheck.outgoing', ['period' => $this->period->key]));
            }
        }

        $mails = $volume(Db::table('notification_events')->where('occurred_at', '>=', $this->period->since), 'name')
            ->filter(fn ($row) => (int) $row->total >= $this->thresholds['mails']);
        $mailsBefore = $mails->isEmpty() ? collect() : $volume($before('notification_events')->whereIn('name', $mails->keys()->all()), 'name');
        foreach ($mails as $name => $row) {
            if ((int) $row->total >= 3 * (int) ($mailsBefore[$name]->total ?? 0)) {
                $findings[] = $this->finding('mail_flood', 'medium', class_basename((string) $name), 'notification', (int) $row->total, $row->last_seen,
                    detail: ['before' => (int) ($mailsBefore[$name]->total ?? 0)], url: route('laracheck.notifications', ['period' => $this->period->key]));
            }
        }

        return $findings;
    }

    /**
     * From the recorded requests (these follow sample_rate, thresholds are scaled with it): floods,
     * walking through IDs, many 5xx, one account used from many addresses.
     */
    private function traffic(): array
    {
        $findings = [];
        $t = $this->thresholds;
        $rate = max(0.01, min(1.0, (float) config('laracheck.sample_rate', 1.0)));
        $scaled = fn (int $n) => max(1, (int) ceil($n * $rate));
        $day = max($this->period->since, CarbonImmutable::now()->subDay());
        $requests = fn ($since = null) => Db::table('request_events')->where('occurred_at', '>=', $since ?? $this->period->since)->whereNotNull('ip');

        $minute = Stats::bucket('occurred_at', 60)->getValue(Db::connection()->getQueryGrammar());
        $floods = $requests($day)->selectRaw("ip, {$minute} as bucket_minute, count(*) as total, max(occurred_at) as last_seen")
            ->groupBy('ip', 'bucket_minute')->havingRaw('count(*) >= ?', [$scaled($t['requests_per_minute'])])->get()->groupBy('ip');
        foreach ($floods as $ip => $minutes) {
            $findings[] = $this->finding('request_flood', 'medium', $ip, 'ip', (int) $minutes->sum('total'), $minutes->max('last_seen'),
                detail: ['peak' => (int) round($minutes->max('total') / $rate), 'minutes' => $minutes->count()]);
        }

        $walks = $requests()->where('route', 'like', '%{%')
            ->selectRaw('ip, method, route, count(distinct url) as objects, max(occurred_at) as last_seen')
            ->groupBy('ip', 'method', 'route')->havingRaw('count(distinct url) >= ?', [$scaled($t['distinct_objects'])])->get();
        foreach ($walks as $row) {
            $findings[] = $this->finding('id_enumeration', 'medium', $row->ip, 'ip', (int) $row->objects, $row->last_seen,
                samples: [$row->method.' '.$row->route]);
        }

        $errors = $requests()->where('status_code', '>=', 500)
            ->selectRaw('ip, count(*) as total, max(occurred_at) as last_seen')
            ->groupBy('ip')->havingRaw('count(*) >= ?', [$scaled($t['server_errors'])])->get();
        foreach ($errors as $row) {
            $findings[] = $this->finding('error_fuzzing', 'medium', $row->ip, 'ip', (int) $row->total, $row->last_seen);
        }

        $shared = $requests($day)->whereNotNull('user_id')
            ->selectRaw('user_id, count(distinct ip) as ips, max(occurred_at) as last_seen')
            ->groupBy('user_id')->havingRaw('count(distinct ip) >= ?', [$t['ips_per_account']])->get();
        foreach ($shared as $row) {
            $findings[] = $this->finding('account_sharing', 'low', '#'.$row->user_id, 'account', (int) $row->ips, $row->last_seen,
                detail: ['ips' => (int) $row->ips]);
        }

        return $findings;
    }

    /** Outgoing HTTP calls to cloud metadata endpoints, loopback or private networks. */
    private function outgoing(): array
    {
        $hosts = Db::table('outgoing_request_events')->where('occurred_at', '>=', $this->period->since)
            ->selectRaw('host, count(*) as total, max(occurred_at) as last_seen')->groupBy('host')->get();

        $findings = [];
        foreach ($hosts as $row) {
            $kind = Hosts::classify((string) $row->host);
            if ($kind === 'metadata') {
                $findings[] = $this->finding('ssrf', 'critical', $row->host, 'host', (int) $row->total, $row->last_seen,
                    detail: ['host' => 'metadata'], url: route('laracheck.outgoing', ['period' => $this->period->key]));
            } elseif ($kind !== null && config('laracheck.security.flag_internal_hosts', true)) {
                $findings[] = $this->finding('ssrf', 'low', $row->host, 'host', (int) $row->total, $row->last_seen,
                    detail: ['host' => 'internal'], url: route('laracheck.outgoing', ['period' => $this->period->key]));
            }
        }

        return $findings;
    }

    /** Exceptions that point at an attack: SQL syntax errors, invalid MACs and signatures. */
    private function issues(): array
    {
        $recent = fn () => Issue::where('last_seen_at', '>=', $this->period->since)->where('status', '!=', 'ignored');

        $sql = Db::search($recent()->where('exception_class', 'like', '%QueryException'), ['message'], 'syntax error')
            ->get();
        foreach (['unterminated quoted', 'unrecognized token', 'SQLSTATE[42601]', 'SQLSTATE[42000]'] as $marker) {
            $sql = $sql->merge(Db::search($recent()->where('exception_class', 'like', '%QueryException'), ['message'], $marker)->get());
        }

        $tampering = $recent()->where(fn ($q) => $q
            ->whereIn('exception_class', [
                'Illuminate\\Contracts\\Encryption\\DecryptException',
                'Illuminate\\Routing\\Exceptions\\InvalidSignatureException',
            ])
            ->orWhere(fn ($q) => Db::search($q, ['message'], 'The MAC is invalid'))
        )->get();

        return [
            ...$this->issueFindings('sql_errors', 'high', $sql->unique('id')),
            ...$this->issueFindings('tampering', 'medium', $tampering),
        ];
    }

    private function issueFindings(string $threat, string $severity, Collection $issues): array
    {
        return $issues->map(fn (Issue $issue) => $this->finding($threat, $severity, class_basename($issue->exception_class), 'issue',
            (int) $issue->events_count, (string) $issue->last_seen_at,
            samples: [mb_strimwidth((string) $issue->message, 0, 300, '…')],
            url: route('laracheck.issues.show', [$issue])))->values()->all();
    }

    private function finding(string $threat, string $severity, ?string $subject, string $type, int $count, mixed $lastSeen,
        array $samples = [], array $detail = [], int $served = 0, ?string $url = null): array
    {
        return [
            'threat' => $threat,
            'severity' => $severity,
            'subject' => $subject ?? '?',
            'subject_type' => $type,
            'count' => $count,
            'last_seen' => (string) $lastSeen,
            'samples' => $samples,
            'detail' => $detail,
            'served' => $served,
            'url' => $url ?? ($type === 'ip' && $subject ? route('laracheck.security', ['ip' => $subject, 'period' => $this->period->key]).'#events' : null),
        ];
    }
}
