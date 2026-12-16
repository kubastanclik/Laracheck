@use('Phpguard\Laracheck\Support\Fmt')
@php
    $title = $request ? $request->method.' '.($request->route ?? $request->url) : ($job ? class_basename($job->job) : ($task ? $task->task : 'Trace'));
    $totalQueryMs = $queries->sum('duration_ms');
    $maxQueryMs = max(0.001, (float) $queries->max('duration_ms'));
@endphp
<x-laracheck::layouts.app :title="$title" :crumbs="'Trace '.$traceId">
    @if ($request)
        <x-laracheck::tiles>
            <x-laracheck::tile label="Status" :value="$request->status_code" :bad="$request->status_code >= 500" />
            <x-laracheck::tile label="Czas trwania" :value="Fmt::ms($request->duration_ms)" />
            <x-laracheck::tile label="Zapytania SQL" :value="count($queries)" :hint="Fmt::ms($totalQueryMs).' łącznie'" />
            <x-laracheck::tile label="Cache hit / miss" :value="$request->cache_hits.' / '.$request->cache_misses" />
            <x-laracheck::tile label="Pamięć (szczyt)" :value="Fmt::bytes($request->memory_peak)" />
        </x-laracheck::tiles>
        <x-laracheck::panel body>
            <div class="kv">
                <div>URL</div><div class="mono">{{ $request->url }}</div>
                <div>Czas</div><div class="tabular-nums">{{ Fmt::time($request->occurred_at) }}</div>
                <div>Użytkownik</div><div>{{ $request->user_id ?? '–' }}</div>
                <div>IP</div><div class="mono">{{ $request->ip ?? '–' }}</div>
                <div>Serwer / środowisko</div><div>{{ $request->server ?? '–' }} / {{ $request->environment ?? '–' }}</div>
            </div>
        </x-laracheck::panel>
    @elseif ($job)
        <x-laracheck::tiles>
            <x-laracheck::tile label="Status" :value="$job->status" :bad="$job->status === 'failed'" />
            <x-laracheck::tile label="Czas trwania" :value="Fmt::ms($job->duration_ms)" />
            <x-laracheck::tile label="Kolejka" :value="$job->queue ?? '–'" />
            <x-laracheck::tile label="Próba" :value="$job->attempt" />
            <x-laracheck::tile label="Zapytania SQL" :value="count($queries)" :hint="Fmt::ms($totalQueryMs).' łącznie'" />
        </x-laracheck::tiles>
        @if ($job->exception)<x-laracheck::panel title="Błąd" body><pre class="block-code text-critical">{{ $job->exception }}</pre></x-laracheck::panel>@endif
    @elseif ($task)
        <x-laracheck::tiles>
            <x-laracheck::tile label="Status" :value="$task->status" :bad="$task->status === 'failed'" />
            <x-laracheck::tile label="Czas trwania" :value="Fmt::ms($task->duration_ms)" />
            <x-laracheck::tile label="Harmonogram" :value="$task->expression ?? '–'" />
        </x-laracheck::tiles>
    @endif

    @if ($exceptions->isNotEmpty())
        <x-laracheck::panel title="Wyjątki">
            @foreach ($exceptions as $e)
                <a href="{{ route('laracheck.issues.show', [$e->issue_id, 'event' => $e->id]) }}" class="flex items-start justify-between gap-4 border-b border-line-soft px-5 py-3 no-underline last:border-0 hover:bg-sunken/50 hover:text-ink">
                    <div class="min-w-0"><div class="font-medium text-critical">{{ $e->exception_class }}</div><div class="truncate text-[13px] text-muted">{{ $e->message }}</div></div>
                    <div class="shrink-0 text-xs text-faint tabular-nums">{{ Fmt::time($e->occurred_at) }}</div>
                </a>
            @endforeach
        </x-laracheck::panel>
    @endif

    <x-laracheck::panel title="Zapytania SQL" :sub="count($queries).' zapytań, łącznie '.Fmt::ms($totalQueryMs)">
        <x-slot:aside>@if ($repeated->isNotEmpty())<span class="chip chip-dot chip-warning">N+1: {{ $repeated->count() }} {{ $repeated->count() === 1 ? 'powtarzane zapytanie' : 'powtarzane zapytania' }}</span>@endif</x-slot:aside>
        @forelse ($queries as $q)
            @php $isRepeated = $repeated->has($q->sql_hash); @endphp
            <div class="grid grid-cols-[1fr_auto] items-start gap-4 border-b border-line-soft px-5 py-2.5 last:border-0 {{ $isRepeated ? 'bg-warning/[0.06]' : '' }}">
                <div class="min-w-0">
                    <div class="sql">{{ $q->statement }}</div>
                    <div class="mt-0.5 text-xs text-faint">{{ $q->location ?? '' }}@if ($isRepeated) · <span class="font-medium text-warning">powtórzone {{ $repeated[$q->sql_hash] }}×</span>@endif</div>
                </div>
                <div class="flex w-28 items-center justify-end gap-2">
                    <div class="h-1.5 grow overflow-hidden rounded-full bg-sunken" aria-hidden="true"><div class="h-full rounded-full bg-series" style="width: {{ max(2, round($q->duration_ms / $maxQueryMs * 100)) }}%"></div></div>
                    <span class="w-14 text-right text-[12.5px] tabular-nums">{{ Fmt::ms($q->duration_ms) }}</span>
                </div>
            </div>
        @empty
            <x-laracheck::empty title="Brak zapytań SQL w tym trace" hint="Albo request nie został wylosowany do próbkowania (LARACHECK_SAMPLE_RATE)." />
        @endforelse
    </x-laracheck::panel>

    @if ($outgoing->isNotEmpty())
        <x-laracheck::panel title="Wychodzące HTTP">
            <table class="data"><tbody>
            @foreach ($outgoing as $o)
                <tr>
                    <td class="mono max-w-0 w-full truncate"><span class="method">{{ $o->method }}</span>{{ $o->url }}</td>
                    <td>@if ($o->status_code)<x-laracheck::http-status :code="$o->status_code" />@else<span class="chip chip-critical">błąd połączenia</span>@endif</td>
                    <td class="num">{{ Fmt::ms($o->duration_ms) }}</td>
                </tr>
            @endforeach
            </tbody></table>
        </x-laracheck::panel>
    @endif

    @if ($notifications->isNotEmpty())
        <x-laracheck::panel title="Maile i powiadomienia">
            <table class="data"><tbody>
            @foreach ($notifications as $n)
                <tr><td class="mono w-full">{{ $n->name }}</td><td class="text-faint">{{ $n->channel }}</td><td>@if ($n->failed)<span class="chip chip-dot chip-critical">Błąd</span>@else<span class="chip chip-dot chip-good">Wysłano</span>@endif</td></tr>
            @endforeach
            </tbody></table>
        </x-laracheck::panel>
    @endif
</x-laracheck::layouts.app>
