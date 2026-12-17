@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Support\I18n')
@use('Phpguard\Laracheck\Support\Highlighter')
@php
    $payload = $event?->payload ?? [];
    $exception = $payload['exception'] ?? [];
    $request = $payload['request'] ?? null;
    $user = $payload['user'] ?? null;
    $browser = $payload['context']['browser'] ?? null;
    $extra = $issue->platform === 'javascript' ? ($payload['context']['extra'] ?? []) : ($payload['context'] ?? []);
    $json = fn ($v) => json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    // the replay position of this event, on the browser's clock (see SessionController)
    $replayAt = $session && $event ? $event->occurred_at->getTimestampMs() - (int) $session->clock_skew_ms : null;
@endphp
<x-laracheck::layouts.app :period="$period" :title="class_basename($issue->exception_class)" :crumbs="I18n::t('Issues')">
    <x-slot:actions>
        @foreach (['resolved' => I18n::t('Mark as resolved'), 'ignored' => I18n::t('Ignore'), 'unresolved' => I18n::t('Reopen')] as $status => $label)
            @if ($issue->status !== $status)
                <form method="POST" action="{{ route('laracheck.issues.update', [$issue]) }}">
                    @csrf @method('PATCH')<input type="hidden" name="status" value="{{ $status }}">
                    <button class="btn {{ $status === 'resolved' ? 'btn-primary' : '' }}" type="submit">{{ $label }}</button>
                </form>
            @endif
        @endforeach
    </x-slot:actions>

    <x-laracheck::panel body>
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <div class="flex items-center gap-2"><x-laracheck::platform :platform="$issue->platform" /><span class="font-mono text-[15px] font-medium break-all">{{ $issue->exception_class }}</span></div>
                <p class="mt-1.5 max-w-[80ch] text-[15px] leading-relaxed text-ink">{{ $exception['message'] ?? $issue->message }}</p>
                @if ($issue->file)<div class="mt-2 font-mono text-xs text-faint">{{ $issue->file }}:{{ $issue->line }}</div>@endif
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <x-laracheck::status-chip :status="$issue->status" />
                @if ($issue->is_regression && $issue->status === 'unresolved')<span class="chip chip-dot chip-warning">{{ I18n::t('Regression') }}</span>@endif
                @if ($session)
                    <a href="{{ route('laracheck.sessions.show', [$session->id, 't' => $replayAt]) }}" class="btn btn-sm">
                        <svg viewBox="0 0 24 24" class="size-3.5" fill="currentColor" aria-hidden="true"><path d="M8 5.5v13l11-6.5z"/></svg>
                        {{ $session->has_replay ? I18n::t('Watch session replay') : I18n::t('Open session') }}
                    </a>
                @endif
            </div>
        </div>
    </x-laracheck::panel>

    <x-laracheck::tiles>
        <x-laracheck::tile :label="I18n::t('Events')" :value="Fmt::num($issue->events_count)" />
        <x-laracheck::tile :label="I18n::t('Users')" :value="Fmt::num($usersAffected)" />
        <x-laracheck::tile :label="I18n::t('First seen')" :value="Fmt::ago($issue->first_seen_at)" />
        <x-laracheck::tile :label="I18n::t('Last seen')" :value="Fmt::ago($issue->last_seen_at)" />
        <x-laracheck::tile label="Release" :value="$issue->last_release ?? '–'" />
    </x-laracheck::tiles>

    <x-laracheck::panel :title="I18n::t('Events over time')" body><x-laracheck::chart :series="$series" tone="critical" :label="I18n::t('Events of this issue over time')" /></x-laracheck::panel>

    @if ($event)
        <x-laracheck::panel title="Stack trace" :sub="I18n::t('event from :time', ['time' => Fmt::time($event->occurred_at)])" body>
            <x-slot:aside>@if ($hasTrace)<a href="{{ route('laracheck.traces.show', [$event->trace_id]) }}" class="text-faint no-underline hover:text-ink">{{ $issue->platform === 'javascript' ? I18n::t('Server request of this page') : I18n::t('Full trace (SQL, HTTP)') }} →</a>@endif</x-slot:aside>
            @include('laracheck::issues._exception', ['exception' => $exception])
            @foreach ($exception['previous'] ?? [] as $previous)
                <div class="mt-6 mb-2 text-[13px]"><span class="text-faint">{{ I18n::t('Caused by') }}</span> <span class="font-mono font-medium">{{ $previous['class'] ?? '' }}</span></div>
                <p class="mb-3 text-muted">{{ $previous['message'] ?? '' }}</p>
                @include('laracheck::issues._exception', ['exception' => $previous])
            @endforeach
            @if (! empty($exception['stack']))
                <details class="mt-4">
                    <summary class="cursor-pointer text-xs text-faint hover:text-ink">{{ I18n::t('Raw stack') }}</summary>
                    <pre class="block-code mt-2">{{ $exception['stack'] }}</pre>
                </details>
            @endif
        </x-laracheck::panel>

        <div class="grid gap-5 lg:grid-cols-2">
            <x-laracheck::panel :title="$browser ? I18n::t('Browser') : 'Request'" body>
                @if ($browser)
                    <div class="kv">
                        @isset($browser['url'])<div>URL</div><div class="mono">{{ $browser['url'] }}</div>@endisset
                        @isset($browser['user_agent'])<div>{{ I18n::t('Browser') }}</div><div>{{ $browser['user_agent'] }}</div>@endisset
                        @isset($browser['screen'])<div>{{ I18n::t('Screen') }}</div><div class="tabular-nums">{{ $browser['screen'] }}</div>@endisset
                        @isset($browser['mechanism'])<div>{{ I18n::t('Caught by') }}</div><div class="mono">{{ $browser['mechanism'] }}</div>@endisset
                        @if ($session)<div>{{ I18n::t('Session') }}</div><div><a href="{{ route('laracheck.sessions.show', [$session->id, 't' => $replayAt]) }}" class="mono">{{ $session->id }}</a></div>@endif
                    </div>
                @elseif ($request)
                    <div class="kv">
                        <div>URL</div><div><span class="method">{{ $request['method'] ?? '' }}</span><span class="mono">{{ $request['url'] ?? '' }}</span></div>
                        @isset($request['route'])<div>{{ I18n::t('Route') }}</div><div class="mono">{{ $request['route'] }}</div>@endisset
                        @isset($request['ip'])<div>IP</div><div class="mono">{{ $request['ip'] }}</div>@endisset
                        @if ($session)<div>{{ I18n::t('Session') }}</div><div><a href="{{ route('laracheck.sessions.show', [$session->id, 't' => $replayAt]) }}" class="mono">{{ $session->id }}</a></div>@endif
                        @foreach ($request['headers'] ?? [] as $name => $value)
                            <div class="mono">{{ $name }}</div><div class="mono">{{ is_array($value) ? implode(', ', $value) : $value }}</div>
                        @endforeach
                        @if (! empty($request['body']))<div>Body</div><div><pre class="block-code">{{ $json($request['body']) }}</pre></div>@endif
                    </div>
                @else
                    <p class="text-faint">{{ I18n::t('Thrown outside an HTTP request (console, job or scheduler).') }}</p>
                @endif
            </x-laracheck::panel>
            <x-laracheck::panel :title="I18n::t('Context')" body>
                <div class="kv">
                    @foreach ($user ?? [] as $k => $v)<div>user.{{ $k }}</div><div>{{ is_scalar($v) ? $v : json_encode($v) }}</div>@endforeach
                    <div>{{ I18n::t('Environment') }}</div><div>{{ $event->environment ?? '–' }}</div>
                    <div>Release</div><div>{{ $event->release ?? '–' }}</div>
                    @if ($issue->platform !== 'javascript')<div>{{ I18n::t('Server') }}</div><div>{{ $event->server ?? '–' }}</div>@endif
                    @foreach ($payload['runtime'] ?? [] as $k => $v)<div>{{ $k }}</div><div>{{ is_scalar($v) ? $v : json_encode($v) }}</div>@endforeach
                    @foreach ($payload['tags'] ?? [] as $k => $v)<div>tag: {{ $k }}</div><div>{{ is_scalar($v) ? $v : json_encode($v) }}</div>@endforeach
                </div>
                @if (! empty($extra))
                    <h3 class="mt-5 mb-2 text-[13px] font-semibold">{{ I18n::t('Additional data') }}</h3>
                    <pre class="block-code">{{ $json($extra) }}</pre>
                @endif
            </x-laracheck::panel>
        </div>

        @if (! empty($payload['breadcrumbs']))
            <x-laracheck::panel title="Breadcrumbs" :sub="I18n::t('what happened before the error')">
                <table class="data">
                    <thead><tr><th>{{ I18n::t('Time') }}</th><th>{{ I18n::t('Type') }}</th><th>{{ I18n::t('Details') }}</th></tr></thead>
                    <tbody>
                    @foreach ($payload['breadcrumbs'] as $crumb)
                        @php $data = $crumb['data'] ?? []; @endphp
                        <tr>
                            <td class="whitespace-nowrap text-faint tabular-nums">{{ isset($crumb['timestamp']) ? Fmt::epoch($crumb['timestamp'], 'H:i:s.v') : '' }}</td>
                            <td><span class="chip">{{ $crumb['type'] ?? 'log' }}</span></td>
                            <td class="w-full">
                                @if (($crumb['type'] ?? '') === 'query')
                                    <span class="sql">{!! Highlighter::sql($crumb['message'] ?? '') !!}</span>
                                @else
                                    <span class="mono break-all">{{ $crumb['message'] ?? '' }}</span>
                                @endif
                                @if (isset($data['status']) || isset($data['trace_id']))
                                    <span class="ml-1 inline-flex items-center gap-2 align-middle">
                                        @isset($data['status'])<x-laracheck::http-status :code="(int) $data['status']" />@endisset
                                        @isset($data['trace_id'])<a href="{{ route('laracheck.traces.show', $data['trace_id']) }}" class="text-xs">trace →</a>@endisset
                                    </span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </x-laracheck::panel>
        @endif
    @endif

    <x-laracheck::panel :title="I18n::t('Recent events')">
        <table class="data">
            <thead><tr><th>{{ I18n::t('Time') }}</th><th>{{ I18n::t('User') }}</th><th>{{ I18n::t('Environment') }}</th><th>Release</th><th class="hidden md:table-cell">{{ $issue->platform === 'javascript' ? I18n::t('Session') : I18n::t('Server') }}</th></tr></thead>
            <tbody>
            @foreach ($recentEvents as $e)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('laracheck.issues.show', [$issue, 'event' => $e->id]) }}" class="tabular-nums">{{ Fmt::time($e->occurred_at) }}</a> @if ($event && $e->id === $event->id)<span class="chip chip-info ml-1">{{ I18n::t('shown') }}</span>@endif</td>
                    <td>{{ $e->user_identifier ?? '–' }}</td>
                    <td>{{ $e->environment ?? '–' }}</td>
                    <td>{{ $e->release ?? '–' }}</td>
                    <td class="hidden whitespace-nowrap text-faint md:table-cell">
                        @if ($issue->platform !== 'javascript'){{ $e->server ?? '–' }}@endif
                        @if ($e->session_id)<a href="{{ route('laracheck.sessions.show', $e->session_id) }}" class="ml-1 text-xs" title="{{ I18n::t('Browser session') }}">▶ {{ Str::limit($e->session_id, 8, '…') }}</a>@endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </x-laracheck::panel>

    <form method="POST" action="{{ route('laracheck.issues.destroy', [$issue]) }}" onsubmit="return confirm(this.dataset.confirm)" data-confirm="{{ I18n::t('Delete this issue and all its events?') }}">
        @csrf @method('DELETE')<button class="btn btn-sm btn-danger" type="submit">{{ I18n::t('Delete issue') }}</button>
    </form>
</x-laracheck::layouts.app>
