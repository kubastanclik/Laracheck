@use('Phpguard\Laracheck\Support\Fmt')
@php
    $title = $request ? $request->method.' '.($request->route ?? $request->url) : ($job ? class_basename($job->job) : ($task ? $task->task : 'Trace'));
    $totalQueryMs = $queries->sum('duration_ms');
@endphp
<x-laracheck::layouts.app :title="$title" :crumbs="'Trace '.$traceId">
    @if ($request)
        <div class="tiles">
            <x-laracheck::tile label="Status" :value="$request->status_code" :bad="$request->status_code >= 500" />
            <x-laracheck::tile label="Czas trwania" :value="Fmt::ms($request->duration_ms)" />
            <x-laracheck::tile label="Zapytania SQL" :value="count($queries).' / '.Fmt::ms($totalQueryMs)" />
            <x-laracheck::tile label="Cache hit / miss" :value="$request->cache_hits.' / '.$request->cache_misses" />
            <x-laracheck::tile label="Pamięć (szczyt)" :value="Fmt::bytes($request->memory_peak)" />
        </div>
        <div class="card"><div class="card-body kv">
            <div>URL</div><div class="mono">{{ $request->url }}</div>
            <div>Czas</div><div>{{ Fmt::time($request->occurred_at) }}</div>
            <div>Użytkownik</div><div>{{ $request->user_id ?? '–' }}</div>
            <div>IP</div><div>{{ $request->ip ?? '–' }}</div>
            <div>Serwer / środowisko</div><div>{{ $request->server ?? '–' }} / {{ $request->environment ?? '–' }}</div>
        </div></div>
    @elseif ($job)
        <div class="tiles">
            <x-laracheck::tile label="Status" :value="$job->status" :bad="$job->status === 'failed'" />
            <x-laracheck::tile label="Czas trwania" :value="Fmt::ms($job->duration_ms)" />
            <x-laracheck::tile label="Kolejka" :value="$job->queue ?? '–'" />
            <x-laracheck::tile label="Próba" :value="$job->attempt" />
            <x-laracheck::tile label="Zapytania SQL" :value="count($queries).' / '.Fmt::ms($totalQueryMs)" />
        </div>
        @if ($job->exception)<div class="card"><div class="card-body"><pre class="block">{{ $job->exception }}</pre></div></div>@endif
    @elseif ($task)
        <div class="tiles">
            <x-laracheck::tile label="Status" :value="$task->status" :bad="$task->status === 'failed'" />
            <x-laracheck::tile label="Czas trwania" :value="Fmt::ms($task->duration_ms)" />
            <x-laracheck::tile label="Harmonogram" :value="$task->expression ?? '–'" />
        </div>
    @endif

    @if ($exceptions->isNotEmpty())
        <div class="card">
            <div class="card-head"><h2>Wyjątki</h2></div>
            <table><tbody>
            @foreach ($exceptions as $e)
                <tr><td><a href="{{ route('laracheck.issues.show', [$e->issue_id, 'event' => $e->id]) }}"><strong>{{ $e->exception_class }}</strong></a><div class="muted">{{ $e->message }}</div></td><td class="faint">{{ Fmt::time($e->occurred_at) }}</td></tr>
            @endforeach
            </tbody></table>
        </div>
    @endif

    <div class="card">
        <div class="card-head">
            <h2>Zapytania SQL <span class="sub">· {{ count($queries) }} zapytań, łącznie {{ Fmt::ms($totalQueryMs) }}</span></h2>
            @if ($repeated->isNotEmpty())<span class="chip warning">N+1: {{ $repeated->count() }} powtarzane zapytanie(a)</span>@endif
        </div>
        @forelse ($queries as $q)
            <div class="span-row {{ $repeated->has($q->sql_hash) ? 'repeated' : '' }}">
                <div>
                    <div class="sql">{{ $q->statement }}</div>
                    <div class="faint">{{ $q->location ?? '' }} @if ($repeated->has($q->sql_hash))· <strong>powtórzone {{ $repeated[$q->sql_hash] }}×</strong>@endif</div>
                </div>
                <div class="num">{{ Fmt::ms($q->duration_ms) }}</div>
            </div>
        @empty
            <div class="empty">Brak zapytań SQL w tym trace (lub request nie został wylosowany do próbkowania).</div>
        @endforelse
    </div>

    @if ($outgoing->isNotEmpty())
        <div class="card">
            <div class="card-head"><h2>Wychodzące HTTP</h2></div>
            <table><tbody>
            @foreach ($outgoing as $o)
                <tr>
                    <td class="mono truncate"><span class="method">{{ $o->method }}</span>{{ $o->url }}</td>
                    <td>@if ($o->status_code)<x-laracheck::http-status :code="$o->status_code" />@else<span class="chip critical">błąd połączenia</span>@endif</td>
                    <td class="num">{{ Fmt::ms($o->duration_ms) }}</td>
                </tr>
            @endforeach
            </tbody></table>
        </div>
    @endif

    @if ($notifications->isNotEmpty())
        <div class="card">
            <div class="card-head"><h2>Maile i powiadomienia</h2></div>
            <table><tbody>
            @foreach ($notifications as $n)
                <tr><td class="mono">{{ $n->name }}</td><td>{{ $n->channel }}</td><td>@if ($n->failed)<span class="chip critical">Błąd</span>@else<span class="chip good">Wysłano</span>@endif</td></tr>
            @endforeach
            </tbody></table>
        </div>
    @endif
</x-laracheck::layouts.app>
