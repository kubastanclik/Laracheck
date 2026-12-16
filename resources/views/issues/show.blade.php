@use('Phpguard\Laracheck\Support\Fmt')
@php
    $payload = $event?->payload ?? [];
    $exception = $payload['exception'] ?? [];
    $request = $payload['request'] ?? null;
    $user = $payload['user'] ?? null;
    $json = fn ($v) => json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
@endphp
<x-laracheck::layouts.app :period="$period" :title="class_basename($issue->exception_class)" crumbs="Błędy">
    <x-slot:actions>
        @foreach (['resolved' => 'Oznacz jako rozwiązany', 'ignored' => 'Ignoruj', 'unresolved' => 'Otwórz ponownie'] as $status => $label)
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
                <div class="font-mono text-[15px] font-medium break-all">{{ $issue->exception_class }}</div>
                <p class="mt-1.5 max-w-[80ch] text-[15px] leading-relaxed text-ink">{{ $exception['message'] ?? $issue->message }}</p>
                @if ($issue->file)<div class="mt-2 font-mono text-xs text-faint">{{ $issue->file }}:{{ $issue->line }}</div>@endif
            </div>
            <div class="flex gap-2">
                <x-laracheck::status-chip :status="$issue->status" />
                @if ($issue->is_regression && $issue->status === 'unresolved')<span class="chip chip-dot chip-warning">Regresja</span>@endif
            </div>
        </div>
    </x-laracheck::panel>

    <x-laracheck::tiles>
        <x-laracheck::tile label="Wystąpienia" :value="Fmt::num($issue->events_count)" />
        <x-laracheck::tile label="Użytkownicy" :value="Fmt::num($usersAffected)" />
        <x-laracheck::tile label="Pierwszy raz" :value="Fmt::ago($issue->first_seen_at)" />
        <x-laracheck::tile label="Ostatnio" :value="Fmt::ago($issue->last_seen_at)" />
        <x-laracheck::tile label="Release" :value="$issue->last_release ?? '–'" />
    </x-laracheck::tiles>

    <x-laracheck::panel title="Wystąpienia w czasie" body><x-laracheck::chart :series="$series" tone="critical" label="Wystąpienia tego błędu w czasie" /></x-laracheck::panel>

    @if ($event)
        <x-laracheck::panel title="Stack trace" :sub="'zdarzenie z '.Fmt::time($event->occurred_at)" body>
            <x-slot:aside>@if ($hasTrace)<a href="{{ route('laracheck.traces.show', [$event->trace_id]) }}" class="text-faint no-underline hover:text-ink">Cały trace (SQL, HTTP) →</a>@endif</x-slot:aside>
            @include('laracheck::issues._exception', ['exception' => $exception])
            @foreach ($exception['previous'] ?? [] as $previous)
                <div class="mt-6 mb-2 text-[13px]"><span class="text-faint">Spowodowany przez</span> <span class="font-mono font-medium">{{ $previous['class'] ?? '' }}</span></div>
                <p class="mb-3 text-muted">{{ $previous['message'] ?? '' }}</p>
                @include('laracheck::issues._exception', ['exception' => $previous])
            @endforeach
        </x-laracheck::panel>

        <div class="grid gap-5 lg:grid-cols-2">
            <x-laracheck::panel title="Request" body>
                @if ($request)
                    <div class="kv">
                        <div>URL</div><div><span class="method">{{ $request['method'] ?? '' }}</span><span class="mono">{{ $request['url'] ?? '' }}</span></div>
                        @isset($request['route'])<div>Trasa</div><div class="mono">{{ $request['route'] }}</div>@endisset
                        @isset($request['ip'])<div>IP</div><div class="mono">{{ $request['ip'] }}</div>@endisset
                        @foreach ($request['headers'] ?? [] as $name => $value)
                            <div class="mono">{{ $name }}</div><div class="mono">{{ is_array($value) ? implode(', ', $value) : $value }}</div>
                        @endforeach
                        @if (! empty($request['body']))<div>Body</div><div><pre class="block-code">{{ $json($request['body']) }}</pre></div>@endif
                    </div>
                @else
                    <p class="text-faint">Wyjątek spoza requestu HTTP (konsola, job lub scheduler).</p>
                @endif
            </x-laracheck::panel>
            <x-laracheck::panel title="Kontekst" body>
                <div class="kv">
                    @foreach ($user ?? [] as $k => $v)<div>user.{{ $k }}</div><div>{{ is_scalar($v) ? $v : json_encode($v) }}</div>@endforeach
                    <div>Środowisko</div><div>{{ $event->environment ?? '–' }}</div>
                    <div>Release</div><div>{{ $event->release ?? '–' }}</div>
                    <div>Serwer</div><div>{{ $event->server ?? '–' }}</div>
                    @foreach ($payload['runtime'] ?? [] as $k => $v)<div>{{ $k }}</div><div>{{ is_scalar($v) ? $v : json_encode($v) }}</div>@endforeach
                    @foreach ($payload['tags'] ?? [] as $k => $v)<div>tag: {{ $k }}</div><div>{{ is_scalar($v) ? $v : json_encode($v) }}</div>@endforeach
                </div>
                @if (! empty($payload['context']))
                    <h3 class="mt-5 mb-2 text-[13px] font-semibold">Dodatkowe dane</h3>
                    <pre class="block-code">{{ $json($payload['context']) }}</pre>
                @endif
            </x-laracheck::panel>
        </div>

        @if (! empty($payload['breadcrumbs']))
            <x-laracheck::panel title="Breadcrumbs" sub="co działo się przed błędem">
                <table class="data">
                    <thead><tr><th>Czas</th><th>Typ</th><th>Treść</th></tr></thead>
                    <tbody>
                    @foreach ($payload['breadcrumbs'] as $crumb)
                        <tr>
                            <td class="whitespace-nowrap text-faint tabular-nums">{{ isset($crumb['timestamp']) ? Fmt::epoch($crumb['timestamp'], 'H:i:s.v') : '' }}</td>
                            <td><span class="chip">{{ $crumb['type'] ?? 'log' }}</span></td>
                            <td class="sql w-full">{{ $crumb['message'] ?? '' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </x-laracheck::panel>
        @endif
    @endif

    <x-laracheck::panel title="Ostatnie wystąpienia">
        <table class="data">
            <thead><tr><th>Czas</th><th>Użytkownik</th><th>Środowisko</th><th>Release</th><th class="hidden md:table-cell">Serwer</th></tr></thead>
            <tbody>
            @foreach ($recentEvents as $e)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('laracheck.issues.show', [$issue, 'event' => $e->id]) }}" class="tabular-nums">{{ Fmt::time($e->occurred_at) }}</a> @if ($event && $e->id === $event->id)<span class="chip chip-info ml-1">wyświetlane</span>@endif</td>
                    <td>{{ $e->user_identifier ?? '–' }}</td>
                    <td>{{ $e->environment ?? '–' }}</td>
                    <td>{{ $e->release ?? '–' }}</td>
                    <td class="hidden text-faint md:table-cell">{{ $e->server ?? '–' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </x-laracheck::panel>

    <form method="POST" action="{{ route('laracheck.issues.destroy', [$issue]) }}" onsubmit="return confirm('Usunąć ten błąd i wszystkie jego wystąpienia?')">
        @csrf @method('DELETE')<button class="btn btn-sm btn-danger" type="submit">Usuń błąd</button>
    </form>
</x-laracheck::layouts.app>
