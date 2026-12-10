@use('Phpguard\Laracheck\Support\Fmt')
@php
    $payload = $event?->payload ?? [];
    $exception = $payload['exception'] ?? [];
    $request = $payload['request'] ?? null;
    $user = $payload['user'] ?? null;
@endphp
<x-laracheck::layouts.app :period="$period" :title="class_basename($issue->exception_class)" crumbs="Błędy">
    <x-slot:actions>
        @foreach (['resolved' => 'Oznacz jako rozwiązany', 'ignored' => 'Ignoruj', 'unresolved' => 'Otwórz ponownie'] as $status => $label)
            @if ($issue->status !== $status)
                <form method="POST" action="{{ route('laracheck.issues.update', [$issue]) }}">
                    @csrf @method('PATCH')<input type="hidden" name="status" value="{{ $status }}">
                    <button class="btn {{ $status === 'resolved' ? 'primary' : '' }}" type="submit">{{ $label }}</button>
                </form>
            @endif
        @endforeach
    </x-slot:actions>

    <div class="card">
        <div class="card-body">
            <div class="row" style="justify-content:space-between;align-items:flex-start">
                <div class="grow" style="min-width:0">
                    <div class="issue-title mono">{{ $issue->exception_class }}</div>
                    <div class="issue-msg">{{ $exception['message'] ?? $issue->message }}</div>
                    @if ($issue->file)<div class="faint mono" style="margin-top:6px">{{ $issue->file }}:{{ $issue->line }}</div>@endif
                </div>
                <div class="row">
                    <x-laracheck::status-chip :status="$issue->status" />
                    @if ($issue->is_regression && $issue->status === 'unresolved')<span class="chip warning">Regresja</span>@endif
                </div>
            </div>
        </div>
    </div>

    <div class="tiles">
        <x-laracheck::tile label="Wystąpienia" :value="Fmt::num($issue->events_count)" />
        <x-laracheck::tile label="Użytkownicy" :value="Fmt::num($usersAffected)" />
        <x-laracheck::tile label="Pierwszy raz" :value="Fmt::ago($issue->first_seen_at)" />
        <x-laracheck::tile label="Ostatnio" :value="Fmt::ago($issue->last_seen_at)" />
        <x-laracheck::tile label="Release" :value="$issue->last_release ?? '–'" />
    </div>

    <div class="card"><div class="card-head"><h2>Wystąpienia w czasie</h2></div><div class="card-body"><x-laracheck::chart :series="$series" tone="critical" label="Wystąpienia tego błędu w czasie" /></div></div>

    @if ($event)
        <div class="card">
            <div class="card-head">
                <h2>Stack trace <span class="sub">· zdarzenie z {{ Fmt::time($event->occurred_at) }}</span></h2>
                @if ($hasTrace)<a href="{{ route('laracheck.traces.show', [$event->trace_id]) }}" class="sub">zobacz cały trace (zapytania, HTTP) →</a>@endif
            </div>
            <div class="card-body">
                @include('laracheck::issues._exception', ['exception' => $exception])
                @foreach ($exception['previous'] ?? [] as $previous)
                    <h3 style="margin:18px 0 8px">Spowodowany przez: <span class="mono">{{ $previous['class'] ?? '' }}</span></h3>
                    <div class="muted" style="margin-bottom:8px">{{ $previous['message'] ?? '' }}</div>
                    @include('laracheck::issues._exception', ['exception' => $previous])
                @endforeach
            </div>
        </div>

        <div class="grid grid-2">
            <div class="card">
                <div class="card-head"><h2>Request</h2></div>
                <div class="card-body">
                    @if ($request)
                        <div class="kv">
                            <div>URL</div><div><span class="method">{{ $request['method'] ?? '' }}</span>{{ $request['url'] ?? '' }}</div>
                            @isset($request['route'])<div>Trasa</div><div class="mono">{{ $request['route'] }}</div>@endisset
                            @isset($request['ip'])<div>IP</div><div>{{ $request['ip'] }}</div>@endisset
                            @foreach ($request['headers'] ?? [] as $name => $value)
                                <div class="mono">{{ $name }}</div><div class="mono">{{ is_array($value) ? implode(', ', $value) : $value }}</div>
                            @endforeach
                            @if (! empty($request['body']))<div>Body</div><div><pre class="block">{{ json_encode($request['body'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre></div>@endif
                        </div>
                    @else
                        <div class="faint">Wyjątek spoza requestu HTTP (konsola, job lub scheduler).</div>
                    @endif
                </div>
            </div>
            <div class="card">
                <div class="card-head"><h2>Kontekst</h2></div>
                <div class="card-body">
                    <div class="kv">
                        @if ($user)
                            @foreach ($user as $k => $v)<div>user.{{ $k }}</div><div>{{ is_scalar($v) ? $v : json_encode($v) }}</div>@endforeach
                        @endif
                        <div>Środowisko</div><div>{{ $event->environment ?? '–' }}</div>
                        <div>Release</div><div>{{ $event->release ?? '–' }}</div>
                        <div>Serwer</div><div>{{ $event->server ?? '–' }}</div>
                        @foreach ($payload['runtime'] ?? [] as $k => $v)<div>{{ $k }}</div><div>{{ is_scalar($v) ? $v : json_encode($v) }}</div>@endforeach
                        @foreach ($payload['tags'] ?? [] as $k => $v)<div>tag: {{ $k }}</div><div>{{ is_scalar($v) ? $v : json_encode($v) }}</div>@endforeach
                    </div>
                    @if (! empty($payload['context']))
                        <h3 style="margin:14px 0 6px">Dodatkowe dane</h3>
                        <pre class="block">{{ json_encode($payload['context'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                    @endif
                </div>
            </div>
        </div>

        @if (! empty($payload['breadcrumbs']))
            <div class="card">
                <div class="card-head"><h2>Breadcrumbs <span class="sub">· co działo się przed błędem</span></h2></div>
                <table>
                    <thead><tr><th>Czas</th><th>Typ</th><th>Treść</th></tr></thead>
                    <tbody>
                    @foreach ($payload['breadcrumbs'] as $crumb)
                        <tr>
                            <td class="faint" style="white-space:nowrap">{{ isset($crumb['timestamp']) ? Fmt::epoch($crumb['timestamp'], 'H:i:s.v') : '' }}</td>
                            <td><span class="chip">{{ $crumb['type'] ?? 'log' }}</span></td>
                            <td class="sql">{{ $crumb['message'] ?? '' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif

    <div class="card">
        <div class="card-head"><h2>Ostatnie wystąpienia</h2></div>
        <table>
            <thead><tr><th>Czas</th><th>Użytkownik</th><th>Środowisko</th><th>Release</th><th>Serwer</th></tr></thead>
            <tbody>
            @foreach ($recentEvents as $e)
                <tr>
                    <td><a href="{{ route('laracheck.issues.show', [$issue, 'event' => $e->id]) }}">{{ Fmt::time($e->occurred_at) }}</a> @if ($event && $e->id === $event->id)<span class="chip info">wyświetlane</span>@endif</td>
                    <td>{{ $e->user_identifier ?? '–' }}</td>
                    <td>{{ $e->environment ?? '–' }}</td>
                    <td>{{ $e->release ?? '–' }}</td>
                    <td>{{ $e->server ?? '–' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    <form method="POST" action="{{ route('laracheck.issues.destroy', [$issue]) }}" onsubmit="return confirm('Usunąć ten błąd i wszystkie jego wystąpienia?')">
        @csrf @method('DELETE')<button class="btn danger sm" type="submit">Usuń błąd</button>
    </form>
</x-laracheck::layouts.app>
