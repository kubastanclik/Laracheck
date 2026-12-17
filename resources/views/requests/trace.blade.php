@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Support\I18n')
@use('Phpguard\Laracheck\Support\Highlighter')
@php
    $title = $request ? $request->method.' '.($request->route ?? $request->url) : ($job ? class_basename($job->job) : ($task ? $task->task : 'Trace'));
    $totalQueryMs = $queries->sum('duration_ms');
    $maxQueryMs = max(0.001, (float) $queries->max('duration_ms'));
    $replayAt = $session && $request ? \Carbon\Carbon::parse($request->occurred_at)->getTimestampMs() - (int) $session->clock_skew_ms : null;
@endphp
<x-laracheck::layouts.app :title="$title" :crumbs="'Trace '.$traceId">
    @if ($session)
        <x-slot:actions>
            <a href="{{ route('laracheck.sessions.show', [$session->id, 't' => $replayAt]) }}" class="btn">
                <svg viewBox="0 0 24 24" class="size-3.5" fill="currentColor" aria-hidden="true"><path d="M8 5.5v13l11-6.5z"/></svg>
                {{ $session->has_replay ? I18n::t('Watch session replay') : I18n::t('Open session') }}
            </a>
        </x-slot:actions>
    @endif
    @if ($request)
        <x-laracheck::tiles>
            <x-laracheck::tile :label="I18n::t('Status')" :value="$request->status_code" :bad="$request->status_code >= 500" />
            <x-laracheck::tile :label="I18n::t('Duration')" :value="Fmt::ms($request->duration_ms)" />
            <x-laracheck::tile :label="I18n::t('SQL queries')" :value="count($queries)" :hint="I18n::t(':time in total', ['time' => Fmt::ms($totalQueryMs)])" />
            <x-laracheck::tile :label="I18n::t('Cache hit / miss')" :value="$request->cache_hits.' / '.$request->cache_misses" />
            <x-laracheck::tile :label="I18n::t('Memory (peak)')" :value="Fmt::bytes($request->memory_peak)" />
        </x-laracheck::tiles>
        <x-laracheck::panel body>
            <div class="kv">
                <div>URL</div><div class="mono">{{ $request->url }}</div>
                <div>{{ I18n::t('Time') }}</div><div class="tabular-nums">{{ Fmt::time($request->occurred_at) }}</div>
                <div>{{ I18n::t('User') }}</div><div>{{ $request->user_id ?? '–' }}</div>
                <div>IP</div><div class="mono">{{ $request->ip ?? '–' }}</div>
                <div>{{ I18n::t('Server / environment') }}</div><div>{{ $request->server ?? '–' }} / {{ $request->environment ?? '–' }}</div>
                @if ($session)<div>{{ I18n::t('Browser session') }}</div><div><a href="{{ route('laracheck.sessions.show', [$session->id, 't' => $replayAt]) }}" class="mono">{{ $session->id }}</a></div>@endif
            </div>
        </x-laracheck::panel>
    @elseif ($job)
        <x-laracheck::tiles>
            <x-laracheck::tile :label="I18n::t('Status')" :value="$job->status" :bad="$job->status === 'failed'" />
            <x-laracheck::tile :label="I18n::t('Duration')" :value="Fmt::ms($job->duration_ms)" />
            <x-laracheck::tile :label="I18n::t('Queue')" :value="$job->queue ?? '–'" />
            <x-laracheck::tile :label="I18n::t('Attempt')" :value="$job->attempt" />
            <x-laracheck::tile :label="I18n::t('SQL queries')" :value="count($queries)" :hint="I18n::t(':time in total', ['time' => Fmt::ms($totalQueryMs)])" />
        </x-laracheck::tiles>
        @if ($job->exception)<x-laracheck::panel :title="I18n::t('Error')" body><pre class="block-code text-critical">{{ $job->exception }}</pre></x-laracheck::panel>@endif
    @elseif ($task)
        <x-laracheck::tiles>
            <x-laracheck::tile :label="I18n::t('Status')" :value="$task->status" :bad="$task->status === 'failed'" />
            <x-laracheck::tile :label="I18n::t('Duration')" :value="Fmt::ms($task->duration_ms)" />
            <x-laracheck::tile :label="I18n::t('Schedule')" :value="$task->expression ?? '–'" />
        </x-laracheck::tiles>
    @endif

    @if ($exceptions->isNotEmpty())
        <x-laracheck::panel :title="I18n::t('Exceptions')">
            @foreach ($exceptions as $e)
                <a href="{{ route('laracheck.issues.show', [$e->issue_id, 'event' => $e->id]) }}" class="flex items-start justify-between gap-4 border-b border-line-soft px-5 py-3 no-underline last:border-0 hover:bg-sunken/50 hover:text-ink">
                    <div class="min-w-0"><div class="font-medium text-critical">{{ $e->exception_class }}</div><div class="truncate text-[13px] text-muted">{{ $e->message }}</div></div>
                    <div class="shrink-0 text-xs text-faint tabular-nums">{{ Fmt::time($e->occurred_at) }}</div>
                </a>
            @endforeach
        </x-laracheck::panel>
    @endif

    @if ($logs->isNotEmpty())
        <x-laracheck::panel :title="I18n::t('Logs')" :sub="Fmt::num($logs->count())">
            <table class="data"><tbody>
            @foreach ($logs as $log)
                <tr>
                    <td class="whitespace-nowrap text-faint tabular-nums">{{ Fmt::time($log->occurred_at) }}</td>
                    <td><x-laracheck::log-level :level="$log->level" /></td>
                    <td class="mono w-full break-words">{{ $log->message }}@if ($log->context)<div class="mt-1 truncate font-mono text-xs text-faint">{{ Str::limit($log->context, 300) }}</div>@endif</td>
                </tr>
            @endforeach
            </tbody></table>
        </x-laracheck::panel>
    @endif

    <x-laracheck::panel :title="I18n::t('SQL queries')" :sub="I18n::choice(':count query|:count queries', count($queries)).', '.I18n::t(':time in total', ['time' => Fmt::ms($totalQueryMs)])">
        <x-slot:aside>@if ($repeated->isNotEmpty())<span class="chip chip-dot chip-warning">N+1: {{ I18n::choice(':count repeated query|:count repeated queries', $repeated->count()) }}</span>@endif</x-slot:aside>
        @forelse ($queries as $q)
            @php $isRepeated = $repeated->has($q->sql_hash); @endphp
            <div class="grid grid-cols-[1fr_auto] items-start gap-4 border-b border-line-soft px-5 py-2.5 last:border-0 {{ $isRepeated ? 'bg-warning/[0.06]' : '' }}">
                <div class="min-w-0">
                    <div class="sql">{!! Highlighter::sql($q->statement) !!}</div>
                    <div class="mt-0.5 text-xs text-faint"><x-laracheck::location :value="$q->location" />@if ($isRepeated) · <span class="font-medium text-warning">{{ I18n::t('repeated :count×', ['count' => $repeated[$q->sql_hash]]) }}</span>@endif</div>
                </div>
                <div class="flex w-28 items-center justify-end gap-2">
                    <div class="h-1.5 grow overflow-hidden rounded-full bg-sunken" aria-hidden="true"><div class="h-full rounded-full bg-series" style="width: {{ max(2, round($q->duration_ms / $maxQueryMs * 100)) }}%"></div></div>
                    <span class="w-14 text-right text-[12.5px] tabular-nums">{{ Fmt::ms($q->duration_ms) }}</span>
                </div>
            </div>
        @empty
            <x-laracheck::empty :title="I18n::t('No SQL queries in this trace')" :hint="I18n::t('Or the request was not picked for sampling (LARACHECK_SAMPLE_RATE).')" />
        @endforelse
    </x-laracheck::panel>

    @if ($outgoing->isNotEmpty())
        <x-laracheck::panel :title="I18n::t('Outgoing HTTP')">
            <table class="data"><tbody>
            @foreach ($outgoing as $o)
                <tr>
                    <td class="mono max-w-0 w-full truncate"><span class="method">{{ $o->method }}</span>{{ $o->url }}</td>
                    <td>@if ($o->status_code)<x-laracheck::http-status :code="$o->status_code" />@else<span class="chip chip-critical">{{ I18n::t('connection error') }}</span>@endif</td>
                    <td class="num">{{ Fmt::ms($o->duration_ms) }}</td>
                </tr>
            @endforeach
            </tbody></table>
        </x-laracheck::panel>
    @endif

    @if ($notifications->isNotEmpty())
        <x-laracheck::panel :title="I18n::t('Mail & notifications')">
            <table class="data"><tbody>
            @foreach ($notifications as $n)
                <tr><td class="mono w-full">{{ $n->name }}</td><td class="text-faint">{{ $n->channel }}</td><td>@if ($n->failed)<span class="chip chip-dot chip-critical">{{ I18n::t('Failed') }}</span>@else<span class="chip chip-dot chip-good">{{ I18n::t('Sent') }}</span>@endif</td></tr>
            @endforeach
            </tbody></table>
        </x-laracheck::panel>
    @endif
</x-laracheck::layouts.app>
