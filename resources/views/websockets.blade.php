@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Support\I18n')
@use('Phpguard\Laracheck\Websockets\CloseCodes')
@php
    $yes = fn (bool $ok) => $ok
        ? '<span class="chip chip-good">'.e(I18n::t('Yes')).'</span>'
        : '<span class="chip">'.e(I18n::t('No')).'</span>';
    $nothing = $stats['broadcasts'] === 0 && $stats['connections'] === 0;
@endphp
<x-laracheck::layouts.app :period="$period" :title="'WebSockets'" :crumbs="config('app.name')">
    <x-slot:heading>WebSockets <span class="chip chip-info align-middle">Beta</span></x-slot:heading>

    <div class="flex items-start gap-3 rounded-lg border border-line bg-surface px-4 py-3 text-[13px] text-muted">
        <svg viewBox="0 0 24 24" class="mt-0.5 size-4 shrink-0 text-accent" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M5 12.5a10 10 0 0114 0M8.5 16a5 5 0 017 0M2 9a15 15 0 0120 0M12 19.5h.01"/></svg>
        <p>{{ I18n::t('Events your app broadcasts (Reverb, Pusher, Ably…) and the WebSocket connections the browser SDK sees on your pages. Only metadata is kept: never the content of a payload or a message.') }}</p>
    </div>

    @if (! $setup['broadcasting'] && $nothing)
        <x-laracheck::panel>
            <x-laracheck::empty :title="I18n::t('This app does not broadcast')"
                :hint="I18n::t('BROADCAST_CONNECTION is :driver. Once it points to Reverb, Pusher or Ably, broadcasts and the WebSocket connections of your pages show up here on their own.', ['driver' => $setup['connection'] ?? 'null'])" />
        </x-laracheck::panel>
    @endif

    <x-laracheck::tiles>
        <x-laracheck::tile :label="I18n::t('Broadcasts')" :value="Fmt::num($stats['broadcasts'])" />
        <x-laracheck::tile :label="I18n::t('Failed broadcasts')" :value="Fmt::num($stats['failed'])" :bad="$stats['failed'] > 0" />
        <x-laracheck::tile :label="I18n::t('Broadcast p95')" :value="Fmt::ms($stats['p95'])" />
        <x-laracheck::tile :label="I18n::t('Browser connections')" :value="Fmt::num($stats['connections'])"
            :hint="$stats['sessions'] ? I18n::choice('in :count session|in :count sessions', $stats['sessions']) : null" />
        <x-laracheck::tile :label="I18n::t('Abnormal disconnects')" :value="Fmt::num($stats['abnormal'])" :bad="$stats['abnormal'] > 0" />
        <x-laracheck::tile :label="I18n::t('Messages received')" :value="Fmt::num($stats['messages_in'])"
            :hint="I18n::t(':count sent', ['count' => Fmt::num($stats['messages_out'])])" />
    </x-laracheck::tiles>

    <div class="grid gap-5 lg:grid-cols-3">
        <x-laracheck::panel :title="I18n::t('Broadcasts')" body><x-laracheck::chart :series="$broadcastSeries" :label="I18n::t('Broadcasts over time')" /></x-laracheck::panel>
        <x-laracheck::panel :title="I18n::t('Browser connections')" body><x-laracheck::chart :series="$connectionSeries" :label="I18n::t('Browser connections over time')" /></x-laracheck::panel>

        <x-laracheck::panel :title="I18n::t('Detected setup')">
            <div class="kv px-5 py-4">
                <div>{{ I18n::t('Connection') }}</div><div class="mono">{{ $setup['connection'] ?? '–' }}@if ($setup['driver'] && $setup['driver'] !== $setup['connection']) <span class="text-faint">({{ $setup['driver'] }})</span>@endif</div>
                <div>{{ I18n::t('Server') }}</div><div class="mono">{{ $setup['server'] ?? '–' }}</div>
                <div>Reverb</div><div>{!! $yes($setup['reverb']) !!}</div>
                <div>{{ I18n::t('Channel auth route') }}</div><div>{!! $yes($setup['auth_route']) !!}</div>
                <div>{{ I18n::t('Channels') }}</div>
                <div>
                    @if ($setup['channels'] === null)
                        <span class="text-faint">–</span>
                    @elseif ($setup['channels'] === [])
                        <span class="text-faint">{{ I18n::t('none defined') }}</span>
                    @else
                        <div class="flex flex-wrap gap-1">@foreach (array_slice($setup['channels'], 0, 12) as $channel)<span class="chip mono">{{ $channel }}</span>@endforeach</div>
                        @if (count($setup['channels']) > 12)<div class="mt-1 text-xs text-faint">+{{ count($setup['channels']) - 12 }}</div>@endif
                    @endif
                </div>
            </div>
        </x-laracheck::panel>
    </div>

    <x-laracheck::panel :title="I18n::t('Broadcast events')">
        @if ($events->isEmpty())
            <x-laracheck::empty :title="I18n::t('Nothing broadcast in this period')"
                :hint="I18n::t('Events implementing ShouldBroadcast or ShouldBroadcastNow are recorded when they are sent, by a queue worker or right away.')" />
        @else
            <table class="data">
                <thead><tr><th>{{ I18n::t('Event') }}</th><th class="num">{{ I18n::t('Count') }}</th><th class="num">{{ I18n::t('Failed') }}</th><th class="num">p95</th><th class="num">{{ I18n::t('Payload') }}</th><th>{{ I18n::t('Last seen') }}</th></tr></thead>
                <tbody>
                @foreach ($events as $row)
                    <tr>
                        <td class="w-full max-w-0">
                            <div class="mono truncate font-medium" title="{{ $row->event }}">{{ $row->event }}</div>
                            @if ($row->channels)<div class="mono truncate text-xs text-faint" title="{{ $row->channels }}">{{ $row->channels }}</div>@endif
                        </td>
                        <td class="num font-medium">{{ Fmt::num($row->total) }}</td>
                        <td class="num"><x-laracheck::count :value="(int) $row->failed" /></td>
                        <td class="num">{{ Fmt::ms($row->p95) }}</td>
                        <td class="num text-faint">{{ $row->payload === null ? '–' : ($row->payload < 1024 ? Fmt::num(round($row->payload)).' B' : Fmt::bytes((int) round($row->payload))) }}</td>
                        <td class="whitespace-nowrap text-faint">{{ Fmt::ago($row->last_seen) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </x-laracheck::panel>

    <div class="grid gap-5 lg:grid-cols-2">
        <x-laracheck::panel :title="I18n::t('Channel authorization')" sub="/broadcasting/auth">
            @if ((int) $auth->total === 0)
                <x-laracheck::empty :title="I18n::t('No channel authorization requests')"
                    :hint="I18n::t('Private and presence channels are authorized with a request to /broadcasting/auth when a page subscribes.')" />
            @else
                <div class="kv px-5 py-4">
                    <div>{{ I18n::t('Requests') }}</div><div class="tabular-nums">{{ Fmt::num($auth->total) }}</div>
                    <div>{{ I18n::t('Denied (403)') }}</div><div><x-laracheck::count :value="(int) $auth->denied" tone="warning" /></div>
                    <div>{{ I18n::t('Server errors') }}</div><div><x-laracheck::count :value="(int) $auth->errors" /></div>
                    <div>p95</div><div class="tabular-nums">{{ Fmt::ms($auth->p95) }}</div>
                </div>
                <div class="border-t border-line-soft px-5 py-2.5 text-xs text-faint">
                    {{ I18n::t('Many 403s from one IP address show up under Suspicious activity as access control probing.') }}
                    <a href="{{ route('laracheck.requests.route', ['method' => 'POST', 'route' => 'broadcasting/auth', 'period' => $period->key]) }}" class="ml-1">{{ I18n::t('View requests') }} →</a>
                </div>
            @endif
        </x-laracheck::panel>

        <x-laracheck::panel :title="I18n::t('Close codes')">
            @if ($codes->isEmpty())
                <x-laracheck::empty :title="I18n::t('No closed connections in this period')" />
            @else
                <table class="data">
                    <tbody>
                    @foreach ($codes as $row)
                        <tr>
                            <td class="whitespace-nowrap"><span class="chip mono {{ CloseCodes::isAbnormal((int) $row->close_code, false) ? 'chip-warning' : '' }}">{{ $row->close_code }}</span></td>
                            <td class="w-full">{{ CloseCodes::label((int) $row->close_code) }}</td>
                            <td class="num font-medium">{{ Fmt::num($row->total) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </x-laracheck::panel>
    </div>

    <x-laracheck::panel :title="I18n::t('Connections by server')">
        @if ($hosts->isEmpty())
            <x-laracheck::empty :title="I18n::t('No WebSocket connections seen in browsers')"
                :hint="I18n::t('The browser SDK notices every WebSocket a page opens (Laravel Echo, Pusher or Ably clients, your own code). Set LARACHECK_WEBSOCKETS=false to stop it.')" />
        @else
            <table class="data">
                <thead><tr><th>{{ I18n::t('Server') }}</th><th class="num">{{ I18n::t('Connections') }}</th><th class="num">{{ I18n::t('Abnormal') }}</th><th class="num">{{ I18n::t('Avg. duration') }}</th><th class="num">{{ I18n::t('Messages in / out') }}</th><th class="num">{{ I18n::t('Received') }}</th><th>{{ I18n::t('Last seen') }}</th></tr></thead>
                <tbody>
                @foreach ($hosts as $row)
                    <tr>
                        <td class="mono">{{ $row->host }}</td>
                        <td class="num font-medium">{{ Fmt::num($row->total) }}</td>
                        <td class="num"><x-laracheck::count :value="(int) $row->abnormal" tone="warning" /></td>
                        <td class="num">{{ $row->duration !== null ? Fmt::clock((float) $row->duration) : '–' }}</td>
                        <td class="num text-faint">{{ Fmt::num($row->messages_in) }} / {{ Fmt::num($row->messages_out) }}</td>
                        <td class="num text-faint">{{ Fmt::bytes((int) $row->bytes_in) }}</td>
                        <td class="whitespace-nowrap text-faint">{{ Fmt::ago($row->last_seen) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </x-laracheck::panel>

    @if ($disconnects->isNotEmpty())
        <x-laracheck::panel :title="I18n::t('Recent abnormal disconnects')">
            <table class="data">
                <thead><tr><th>{{ I18n::t('Time') }}</th><th>{{ I18n::t('Reason') }}</th><th>{{ I18n::t('Server') }}</th><th class="num">{{ I18n::t('Open for') }}</th><th></th></tr></thead>
                <tbody>
                @foreach ($disconnects as $row)
                    <tr>
                        <td class="whitespace-nowrap text-faint tabular-nums">{{ Fmt::time($row->closed_at ?? $row->occurred_at) }}</td>
                        <td class="w-full">
                            @if ($row->close_code)<span class="chip chip-warning mono">{{ $row->close_code }}</span>@endif
                            {{ $row->opened_at ? CloseCodes::label($row->close_code) : I18n::t('Never connected') }}
                        </td>
                        <td class="mono whitespace-nowrap">{{ $row->host }}</td>
                        <td class="num">{{ $row->duration_ms !== null ? Fmt::clock((float) $row->duration_ms) : '–' }}</td>
                        <td class="whitespace-nowrap"><a href="{{ route('laracheck.sessions.show', $row->session_id) }}" class="text-xs text-faint no-underline hover:text-ink">{{ I18n::t('Session') }} →</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </x-laracheck::panel>
    @endif

    @if ($failures->isNotEmpty())
        <x-laracheck::panel :title="I18n::t('Failed broadcasts')">
            <table class="data">
                <thead><tr><th>{{ I18n::t('Time') }}</th><th>{{ I18n::t('Event') }}</th><th>{{ I18n::t('Error') }}</th><th></th></tr></thead>
                <tbody>
                @foreach ($failures as $row)
                    <tr>
                        <td class="whitespace-nowrap text-faint tabular-nums">{{ Fmt::time($row->occurred_at) }}</td>
                        <td class="mono whitespace-nowrap">{{ class_basename($row->event) }}</td>
                        <td class="w-full max-w-0"><div class="mono truncate text-critical" title="{{ $row->error }}">{{ $row->error }}</div></td>
                        <td class="whitespace-nowrap"><a href="{{ route('laracheck.traces.show', $row->trace_id) }}" class="text-xs text-faint no-underline hover:text-ink">trace →</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </x-laracheck::panel>
    @endif
</x-laracheck::layouts.app>
