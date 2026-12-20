@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Support\I18n')
@use('Phpguard\Laracheck\Security\Threats')
@php
    $tones = ['critical' => 'chip-critical', 'high' => 'chip-critical', 'medium' => 'chip-warning', 'low' => 'chip-info'];
    $severity = fn (string $s) => '<span class="chip chip-dot '.$tones[$s].'">'.e(Threats::severityLabel($s)).'</span>';
    $groups = Threats::grouped();
    $top10 = array_diff_key($groups, array_flip(Threats::BEYOND_TOP_10));
    $beyond = array_intersect_key($groups, array_flip(Threats::BEYOND_TOP_10));
    $shown = array_slice($findings, 0, 100);
    // two catalog columns with about the same number of threats each
    $split = function (array $part) {
        $total = array_sum(array_map('count', $part));
        $columns = [[], []];
        $n = 0;
        foreach ($part as $category => $items) {
            $columns[$n < $total / 2 ? 0 : 1][$category] = $items;
            $n += count($items);
        }

        return array_filter($columns);
    };
    $kinds = ['login_failed' => ['chip-warning', I18n::t('Failed login')], 'lockout' => ['chip-warning', I18n::t('Lockout')],
        'otp_failed' => ['chip-warning', I18n::t('Wrong 2FA code')], 'login' => ['chip-good', I18n::t('Login')],
        'registered' => ['', I18n::t('Registration')], 'reset_requested' => ['', I18n::t('Password reset link')]];
@endphp
<x-laracheck::layouts.app :period="$period" :title="I18n::t('Suspicious activity')" :crumbs="config('app.name')">
    <x-slot:heading>{{ I18n::t('Suspicious activity') }} <span class="chip chip-info align-middle">Beta</span></x-slot:heading>

    <div class="flex items-start gap-3 rounded-lg border border-line bg-surface px-4 py-3 text-[13px] text-muted">
        <svg viewBox="0 0 24 24" class="mt-0.5 size-4 shrink-0 text-accent" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l7 3v6c0 4.5-3 7.8-7 9-4-1.2-7-4.5-7-9V6l7-3z"/></svg>
        <p>{{ I18n::t('Known attack patterns (OWASP Top 10:2025, OWASP Automated Threats) looked for in the requests, logins and errors laracheck records. It does not block anything and is no substitute for a WAF: treat findings as leads to check, false alarms are possible.') }}</p>
    </div>

    <x-laracheck::tiles>
        <x-laracheck::tile :label="I18n::t('Findings')" :value="Fmt::num($stats['findings'])" :bad="$stats['findings'] > 0" />
        <x-laracheck::tile :label="I18n::t('High severity')" :value="Fmt::num($stats['severe'])" :bad="$stats['severe'] > 0" />
        <x-laracheck::tile :label="I18n::t('Attack requests')" :value="Fmt::num($stats['attacks'])" :bad="$stats['attacks'] > 0" />
        <x-laracheck::tile :label="I18n::t('Failed logins')" :value="Fmt::num($stats['failed_logins'])" />
        <x-laracheck::tile :label="I18n::t('Suspicious IP addresses')" :value="Fmt::num($stats['ips'])" />
    </x-laracheck::tiles>

    <div class="grid gap-5 lg:grid-cols-3">
        <x-laracheck::panel :title="I18n::t('Attacks and failed logins')" body class="lg:col-span-2">
            <x-laracheck::chart :series="$series" tone="critical" :label="I18n::t('Attacks and failed logins over time')" />
        </x-laracheck::panel>

        <x-laracheck::panel :title="I18n::t('Most active IP addresses')">
            @if ($topIps->isEmpty())
                <x-laracheck::empty :title="I18n::t('No suspicious requests in this period')" />
            @else
                <table class="data">
                    <thead><tr><th>{{ I18n::t('IP address') }}</th><th class="num">{{ I18n::t('Attacks') }}</th><th class="num">{{ I18n::t('Logins') }}</th><th class="num">{{ I18n::t('All') }}</th></tr></thead>
                    <tbody>
                    @foreach ($topIps as $row)
                        <tr>
                            <td class="max-w-0 truncate"><a href="{{ Fmt::url(['ip' => $row->ip, 'page' => null]) }}#events" class="mono no-underline" title="{{ I18n::t('Last seen') }}: {{ Fmt::ago($row->last_seen) }}">{{ $row->ip }}</a></td>
                            <td class="num"><x-laracheck::count :value="(int) $row->attacks" /></td>
                            <td class="num"><x-laracheck::count :value="(int) $row->failed_logins" tone="warning" /></td>
                            <td class="num text-faint">{{ Fmt::num($row->total) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </x-laracheck::panel>
    </div>

    <x-laracheck::panel :title="I18n::t('Findings')" :sub="$threat ? $threats[$threat]['title'] : null" id="findings">
        @if ($threat)
            <x-slot:aside><a href="{{ Fmt::url(['threat' => null]) }}#findings" class="text-faint no-underline hover:text-ink">{{ I18n::t('Show all') }} ×</a></x-slot:aside>
        @endif
        @if ($findings === [])
            <x-laracheck::empty :title="I18n::t('Nothing suspicious in this period')"
                :hint="I18n::t('None of the threats below was detected. Failed logins are seen through Laravel\'s Auth events; attacks through the URLs of incoming requests.')" />
        @else
            <table class="data">
                <thead><tr><th>{{ I18n::t('Severity') }}</th><th>{{ I18n::t('Threat') }}</th><th>{{ I18n::t('Source') }}</th><th class="num">{{ I18n::t('Count') }}</th><th>{{ I18n::t('Last seen') }}</th></tr></thead>
                <tbody>
                @foreach ($shown as $f)
                    @php $t = $threats[$f['threat']]; $d = $f['detail']; @endphp
                    <tr>
                        <td class="whitespace-nowrap">{!! $severity($f['severity']) !!}</td>
                        <td class="w-full max-w-0">
                            @if ($f['samples'])
                                <details>
                                    <summary class="cursor-pointer"><span class="font-medium">{{ $t['title'] }}</span> <span class="text-xs text-faint">· {{ $f['threat'] === 'ssrf' && $f['subject_type'] === 'host' ? I18n::t('outgoing HTTP') : $t['ref'] }}</span></summary>
                                    <ul class="mt-1.5 space-y-1">
                                        @foreach ($f['samples'] as $sample)<li class="mono truncate text-xs text-muted" title="{{ $sample }}">{{ $sample }}</li>@endforeach
                                    </ul>
                                </details>
                            @else
                                <span class="font-medium">{{ $t['title'] }}</span> <span class="text-xs text-faint">· {{ $t['ref'] }}</span>
                            @endif
                            @if ($f['served'] > 0 && $f['threat'] === 'sensitive_file')
                                <div class="mt-0.5 text-xs font-medium text-critical">{{ I18n::choice(':count probe got a 2xx response: check that the file is not public.|:count probes got a 2xx response: check that the files are not public.', $f['served']) }}</div>
                            @elseif ($f['served'] > 0)
                                <div class="mt-0.5 text-xs font-medium text-critical">{{ I18n::choice(':count attempt got a 2xx response: check the server for a compromise.|:count attempts got a 2xx response: check the server for a compromise.', $f['served']) }}</div>
                            @elseif ($f['threat'] === 'account_takeover')
                                <div class="mt-0.5 text-xs font-medium text-critical">{{ I18n::t('Logged in from :ip after :count failed attempts. Check the account and reset its password.', ['ip' => $d['ip'], 'count' => Fmt::num($f['count'])]) }}</div>
                            @elseif (isset($d['accounts']) && $d['accounts'] > 1)
                                <div class="mt-0.5 text-xs text-faint">{{ I18n::choice(':count account tried|:count accounts tried', $d['accounts']) }}</div>
                            @elseif (isset($d['ips']))
                                <div class="mt-0.5 text-xs text-faint">{{ I18n::choice('from :count IP address|from :count IP addresses', $d['ips']) }}</div>
                            @elseif (isset($d['peak']))
                                <div class="mt-0.5 text-xs text-faint">{{ I18n::t('Peak :peak requests a minute, :minutes minutes over the limit.', ['peak' => Fmt::num($d['peak']), 'minutes' => Fmt::num($d['minutes'])]) }}</div>
                            @elseif (isset($d['before']))
                                <div class="mt-0.5 text-xs text-faint">{{ I18n::t(':before in the previous period of the same length.', ['before' => Fmt::num($d['before'])]) }}</div>
                            @elseif (($d['host'] ?? null) === 'metadata')
                                <div class="mt-0.5 text-xs font-medium text-critical">{{ I18n::t('The app called a cloud metadata endpoint: this is how stolen cloud credentials usually start.') }}</div>
                            @elseif (($d['host'] ?? null) === 'internal')
                                <div class="mt-0.5 text-xs text-faint">{{ I18n::t('Internal address: expected if the app talks to its own services, otherwise check where the URL comes from.') }}</div>
                            @endif
                        </td>
                        <td class="whitespace-nowrap">
                            @if ($f['url'])
                                <a href="{{ $f['url'] }}" class="mono no-underline">{{ Str::limit($f['subject'], 48) }}</a>
                            @else
                                <span class="mono">{{ Str::limit($f['subject'], 48) }}</span>
                            @endif
                        </td>
                        <td class="num font-medium">{{ Fmt::num($f['count']) }}</td>
                        <td class="whitespace-nowrap text-faint">{{ Fmt::ago($f['last_seen']) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            @if (count($findings) > count($shown))
                <div class="border-t border-line-soft px-5 py-2.5 text-xs text-faint">{{ I18n::t('Showing the first :shown of :total findings.', ['shown' => count($shown), 'total' => count($findings)]) }}</div>
            @endif
        @endif
    </x-laracheck::panel>

    <x-laracheck::panel :title="I18n::t('Threat catalog')" :sub="I18n::choice(':count check|:count checks', count($threats))">
        @foreach ([[I18n::t('OWASP Top 10:2025 and Automated Threats'), $top10], [I18n::t('Beyond the OWASP Top 10'), $beyond]] as [$heading, $part])
            <div class="border-b border-line-soft bg-sunken/60 px-5 py-2 text-xs font-semibold tracking-wide text-muted uppercase">{{ $heading }}</div>
            <div class="grid lg:grid-cols-2 lg:divide-x lg:divide-line-soft">
                @foreach ($split($part) as $column)
                    <div>
                        @foreach ($column as $category => $items)
                            <div class="border-b border-line-soft px-5 pt-3 pb-1 text-xs font-medium text-faint">{{ Threats::category($category) }}</div>
                            @foreach ($items as $key => $t)
                                <div class="flex items-start justify-between gap-3 border-b border-line-soft px-5 py-2">
                                    <div class="min-w-0">
                                        <a href="{{ Fmt::url(['threat' => $key, 'page' => null]) }}#findings" class="text-[13px] font-medium no-underline">{{ $t['title'] }}</a>
                                        <span class="text-xs text-faint">· {{ $t['ref'] }}</span>
                                        <div class="mt-0.5 text-xs text-faint">{{ $t['description'] }}</div>
                                    </div>
                                    <div class="shrink-0 pt-0.5">
                                        @if ($catalog[$key] ?? 0)
                                            <span class="chip chip-critical tabular-nums">{{ I18n::choice(':count finding|:count findings', $catalog[$key]) }}</span>
                                        @else
                                            <span class="chip chip-good">{{ I18n::t('Not detected') }}</span>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        @endforeach
                    </div>
                @endforeach
            </div>
        @endforeach
    </x-laracheck::panel>

    <x-laracheck::panel :title="I18n::t('Configuration')" sub="A02:2025">
        <ul class="grid lg:grid-cols-2">
            @foreach ($checks as $check)
                <li class="flex items-start gap-2.5 border-b border-line-soft px-5 py-2.5">
                    @if ($check['ok'] === true)
                        <svg viewBox="0 0 24 24" class="mt-0.5 size-4 shrink-0 text-good" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-label="OK"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
                    @elseif ($check['ok'] === null)
                        <svg viewBox="0 0 24 24" class="mt-0.5 size-4 shrink-0 text-faint" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-label="{{ I18n::t('Not checked yet') }}"><path d="M9.1 9a3 3 0 015.8 1c0 2-3 3-3 3M12 17h.01"/></svg>
                    @else
                        <svg viewBox="0 0 24 24" class="mt-0.5 size-4 shrink-0 {{ $check['severity'] === 'low' ? 'text-warning' : 'text-critical' }}" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-label="{{ I18n::t('Problem') }}"><path d="M6 6l12 12M18 6L6 18"/></svg>
                    @endif
                    <div class="min-w-0">
                        <div class="text-[13px] {{ $check['ok'] === false ? 'font-medium' : 'text-muted' }}">{{ $check['title'] }}</div>
                        @if ($check['ok'] === false)
                            <div class="mt-0.5 text-xs text-faint">{{ $check['hint'] }}</div>
                        @elseif ($check['ok'] === null)
                            <div class="mt-0.5 text-xs text-faint">{{ I18n::t('Checked on the next HTML page your app serves.') }}</div>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    </x-laracheck::panel>

    <x-laracheck::panel :title="$ip ? I18n::t('Activity of :ip', ['ip' => $ip]) : I18n::t('Recent attacks and failed logins')" id="events">
        @if ($ip)
            <x-slot:aside><a href="{{ Fmt::url(['ip' => null, 'page' => null]) }}#events" class="text-faint no-underline hover:text-ink">{{ I18n::t('All IP addresses') }} ×</a></x-slot:aside>
        @endif
        @if ($events->isEmpty())
            <x-laracheck::empty :title="I18n::t('Nothing recorded in this period')" />
        @else
            <table class="data">
                <thead><tr><th>{{ I18n::t('Time') }}</th><th>{{ I18n::t('Event') }}</th><th>{{ I18n::t('IP address') }}</th><th>{{ I18n::t('Request') }}</th><th>{{ I18n::t('Status') }}</th></tr></thead>
                <tbody>
                @foreach ($events as $e)
                    <tr>
                        <td class="whitespace-nowrap text-faint tabular-nums">{{ Fmt::time($e->occurred_at) }}</td>
                        <td class="whitespace-nowrap">
                            @if (isset($kinds[$e->kind]))
                                <span class="chip {{ $kinds[$e->kind][0] }}">{{ $kinds[$e->kind][1] }}</span>
                            @elseif ($e->signature && isset($threats[$e->signature]))
                                <span class="chip {{ in_array($e->signature, Threats::INFORMATIONAL, true) ? '' : 'chip-critical' }}">{{ $threats[$e->signature]['title'] }}</span>
                            @else
                                <span class="chip">HTTP {{ $e->status_code }}</span>
                            @endif
                            @if ($e->identifier)<span class="mono ml-1 text-xs text-muted" title="{{ $e->identifier }}">{{ Str::limit($e->identifier, 40) }}</span>@endif
                        </td>
                        <td class="whitespace-nowrap"><a href="{{ Fmt::url(['ip' => $e->ip, 'page' => null]) }}#events" class="mono no-underline">{{ $e->ip ?? '–' }}</a></td>
                        <td class="w-full max-w-0">
                            <div class="mono truncate" title="{{ $e->url }}">@if ($e->method)<span class="method">{{ $e->method }}</span>@endif{{ $e->url ?? '–' }}</div>
                            @if ($e->user_agent)<div class="truncate text-xs text-faint" title="{{ $e->user_agent }}">{{ $e->user_agent }}</div>@endif
                        </td>
                        <td>@if ($e->status_code)<x-laracheck::http-status :code="$e->status_code" />@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </x-laracheck::panel>
    {{ $events->links('laracheck::pagination') }}
</x-laracheck::layouts.app>
