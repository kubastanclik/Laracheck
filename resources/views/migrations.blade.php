@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Support\I18n')
@use('Phpguard\Laracheck\Http\Controllers\MigrationController')
@php
    $production = app()->environment('production');
    $statusChip = fn (string $status) => match ($status) {
        'success' => '<span class="chip chip-dot chip-good">'.e(I18n::t('OK')).'</span>',
        'nothing' => '<span class="chip">'.e(I18n::t('Nothing to migrate')).'</span>',
        'interrupted' => '<span class="chip chip-dot chip-critical">'.e(I18n::t('Interrupted')).'</span>',
        default => '<span class="chip chip-dot chip-critical">'.e(I18n::t('Failed')).'</span>',
    };
    $destructive = fn ($run) => in_array($run->command, MigrationController::DESTRUCTIVE, true) || $run->method === 'down';
@endphp
<x-laracheck::layouts.app :period="$period" :title="I18n::t('Migrations')" :crumbs="config('app.name')">
    <x-slot:heading>{{ I18n::t('Migrations') }} <span class="chip chip-info align-middle">Beta</span></x-slot:heading>

    @if ($status['pending'] !== [])
        <div class="flex items-start gap-3 rounded-lg border {{ $production ? 'border-critical/30 bg-critical/6 text-critical' : 'border-warning/30 bg-warning/8 text-warning' }} px-4 py-3 text-[13px]" role="status">
            <svg viewBox="0 0 24 24" class="mt-0.5 size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 9v4m0 4h.01M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z"/></svg>
            <p>{{ I18n::choice(':count migration is deployed but has not run: code that needs it may fail until php artisan migrate runs.|:count migrations are deployed but have not run: code that needs them may fail until php artisan migrate runs.', count($status['pending'])) }}</p>
        </div>
    @endif

    <x-laracheck::tiles>
        <x-laracheck::tile :label="I18n::t('Pending migrations')" :value="$status['available'] ? Fmt::num(count($status['pending'])) : '–'" :bad="$status['pending'] !== []" />
        <x-laracheck::tile :label="I18n::t('Last migration')" :value="$last ? Fmt::ago($last->occurred_at) : '–'"
            :hint="$last ? ($last->command ?? I18n::t('from code')).' · '.I18n::choice(':count migration|:count migrations', (int) $last->migrations_count) : null"
            :bad="$last && in_array($last->status, ['failed', 'interrupted'], true)" />
        <x-laracheck::tile :label="I18n::t('Runs')" :value="Fmt::num($stats['runs'])" :hint="I18n::choice(':count migration|:count migrations', $stats['migrations'])" />
        <x-laracheck::tile :label="I18n::t('Failed runs')" :value="Fmt::num($stats['failed'])" :bad="$stats['failed'] > 0" />
        <x-laracheck::tile :label="I18n::t('Rollbacks and resets')" :value="Fmt::num($stats['destructive'])" :bad="$production && $stats['destructive'] > 0" />
    </x-laracheck::tiles>

    <div class="grid gap-5 lg:grid-cols-2">
        <x-laracheck::panel :title="I18n::t('Status')" :sub="$status['available'] ? I18n::choice(':count migration ran|:count migrations ran', $status['ran']) : null">
            @if (! $status['available'])
                <x-laracheck::empty :title="I18n::t('Could not read the migrations table')" :hint="$status['error']" />
            @else
                <div class="kv px-5 py-4">
                    <div>{{ I18n::t('Last batch') }}</div><div class="tabular-nums">{{ $status['last_batch'] ?? '–' }}@if ($status['last_batch_migrations']) <span class="text-faint">· {{ I18n::choice(':count migration|:count migrations', count($status['last_batch_migrations'])) }}</span>@endif</div>
                    <div>{{ I18n::t('Pending') }}</div>
                    <div>
                        @forelse ($status['pending'] as $name)
                            <div class="mono truncate text-[12.5px] {{ $production ? 'text-critical' : 'text-warning' }}" title="{{ $name }}">{{ $name }}</div>
                        @empty
                            <span class="chip chip-good">{{ I18n::t('Up to date') }}</span>
                        @endforelse
                    </div>
                    @if ($status['missing'])
                        <div>{{ I18n::t('Ran, file missing') }}</div>
                        <div>
                            @foreach (array_slice($status['missing'], 0, 10) as $name)<div class="mono truncate text-[12.5px] text-muted" title="{{ $name }}">{{ $name }}</div>@endforeach
                            <div class="mt-1 text-xs text-faint">{{ I18n::t('In the migrations table but no longer in the code: deleted, renamed, or from a package that is gone. A rollback of their batch will fail.') }}</div>
                        </div>
                    @endif
                </div>
            @endif
        </x-laracheck::panel>

        <x-laracheck::panel :title="I18n::t('Slowest migrations')" :sub="I18n::t('slow from :time', ['time' => Fmt::ms($slowMs)])">
            @if ($slowest->isEmpty())
                <x-laracheck::empty :title="I18n::t('No migrations ran in this period')" />
            @else
                <table class="data">
                    <tbody>
                    @foreach ($slowest as $step)
                        <tr>
                            <td class="w-full max-w-0">
                                <div class="mono truncate text-[12.5px]" title="{{ $step->migration }}">{{ $step->migration }}</div>
                                <div class="text-xs text-faint">{{ $step->method }} · {{ I18n::choice(':count query|:count queries', (int) $step->queries) }} · {{ Fmt::ago($step->occurred_at) }}</div>
                            </td>
                            <td class="num font-medium {{ $step->duration_ms >= $slowMs ? 'text-critical' : '' }}">{{ Fmt::ms($step->duration_ms) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                @if ($slowest->first()->duration_ms >= $slowMs)
                    <div class="border-t border-line-soft px-5 py-2.5 text-xs text-faint">{{ I18n::t('Long migrations can lock their table on MySQL while they run: requests that need it wait or time out.') }}</div>
                @endif
            @endif
        </x-laracheck::panel>
    </div>

    <x-laracheck::panel :title="I18n::t('Runs')">
        @if ($runs->isEmpty())
            <x-laracheck::empty :title="I18n::t('No migration runs in this period')"
                :hint="I18n::t('Every php artisan migrate, rollback, fresh, refresh and reset shows up here once it ends, also a run that only found nothing to do.')" />
        @else
            <table class="data">
                <thead><tr><th>{{ I18n::t('Time') }}</th><th>{{ I18n::t('Command') }}</th><th>{{ I18n::t('Status') }}</th><th class="num">{{ I18n::t('Migrations') }}</th><th class="num">{{ I18n::t('Duration') }}</th><th>{{ I18n::t('Release') }}</th><th>{{ I18n::t('Where') }}</th></tr></thead>
                <tbody>
                @foreach ($runs as $run)
                    @php $runSteps = $steps[$run->id] ?? collect(); @endphp
                    <tr class="{{ $runSteps->isNotEmpty() || $run->error ? '[&>td]:border-b-0' : '' }}">
                        <td class="whitespace-nowrap text-faint tabular-nums">{{ Fmt::time($run->started_at) }}</td>
                        <td class="w-full max-w-0">
                            <span class="mono font-medium">{{ $run->command ?? I18n::t('from code') }}</span>
                            @if ($destructive($run))<span class="chip {{ $production ? 'chip-critical' : 'chip-warning' }} ml-1">{{ $run->method === 'down' ? I18n::t('rollback') : I18n::t('drops tables') }}</span>@endif
                            @if ($run->pretend)<span class="chip ml-1">--pretend</span>@endif
                            @if ($run->forced)<span class="chip ml-1">--force</span>@endif
                            @if ($run->failed_migration)<div class="mono mt-0.5 truncate text-xs text-critical" title="{{ $run->failed_migration }}">{{ $run->failed_migration }}</div>@endif
                        </td>
                        <td class="whitespace-nowrap">{!! $statusChip($run->status) !!}</td>
                        <td class="num font-medium">{{ Fmt::num($run->migrations_count) }}</td>
                        <td class="num">{{ Fmt::ms($run->duration_ms) }}</td>
                        <td class="mono whitespace-nowrap text-xs text-muted">{{ $run->release ?? '–' }}</td>
                        <td class="whitespace-nowrap text-xs text-faint">{{ $run->environment }}@if ($run->user || $run->server)<br><span class="mono">{{ trim(($run->user ?? '').'@'.($run->server ?? ''), '@') }}</span>@endif</td>
                    </tr>
                    @if ($runSteps->isNotEmpty() || $run->error)
                        <tr>
                            <td></td>
                            <td colspan="6" class="!pt-0">
                                <details @if ($run->status === 'failed') open @endif>
                                    <summary class="cursor-pointer text-xs text-faint hover:text-ink">{{ $runSteps->isNotEmpty() ? I18n::choice('Show :count migration|Show :count migrations', $runSteps->count()) : I18n::t('Show the error') }}</summary>
                                    @if ($run->error)<pre class="block-code mt-2 whitespace-pre-wrap text-critical">{{ $run->error }}</pre>@endif
                                    @if ($runSteps->isNotEmpty())
                                        <div class="mt-2 overflow-hidden rounded-lg border border-line-soft">
                                            <table class="data">
                                                <tbody>
                                                @foreach ($runSteps as $step)
                                                    @php $statements = json_decode((string) $step->statements, true) ?: []; @endphp
                                                    <tr>
                                                        <td class="w-full max-w-0">
                                                            @if ($statements)
                                                                <details>
                                                                    <summary class="mono cursor-pointer truncate text-[12.5px] {{ $step->status === 'failed' ? 'text-critical' : '' }}" title="{{ $step->migration }}">{{ $step->migration }}</summary>
                                                                    <pre class="block-code mt-1.5 whitespace-pre-wrap">{{ implode(";\n", $statements) }}@if ($step->queries > count($statements));
-- … {{ I18n::choice(':count more query|:count more queries', $step->queries - count($statements)) }}@endif</pre>
                                                                </details>
                                                            @else
                                                                <div class="mono truncate text-[12.5px] {{ $step->status === 'failed' ? 'text-critical' : '' }}" title="{{ $step->migration }}">{{ $step->migration }}</div>
                                                            @endif
                                                            @if ($step->error && $step->error !== $run->error)<div class="mt-0.5 truncate text-xs text-critical" title="{{ $step->error }}">{{ $step->error }}</div>@endif
                                                        </td>
                                                        <td class="whitespace-nowrap text-xs text-faint">{{ $step->method }}</td>
                                                        <td class="whitespace-nowrap">
                                                            @if ($step->status === 'failed')<span class="chip chip-critical">{{ I18n::t('Failed') }}</span>
                                                            @elseif ($step->status === 'skipped')<span class="chip">{{ I18n::t('Skipped') }}</span>@endif
                                                        </td>
                                                        <td class="num text-xs whitespace-nowrap text-faint">{{ I18n::choice(':count query|:count queries', (int) $step->queries) }}</td>
                                                        <td class="num whitespace-nowrap {{ $step->duration_ms >= $slowMs ? 'font-medium text-critical' : '' }}">{{ $step->duration_ms !== null ? Fmt::ms($step->duration_ms) : '–' }}</td>
                                                    </tr>
                                                @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    @endif
                                </details>
                            </td>
                        </tr>
                    @endif
                @endforeach
                </tbody>
            </table>
        @endif
    </x-laracheck::panel>
    {{ $runs->links('laracheck::pagination') }}
</x-laracheck::layouts.app>
