@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Support\I18n')
<x-laracheck::layouts.app :period="$period" :title="I18n::t('Scheduler')" :crumbs="config('app.name')">
    <x-slot:actions><x-laracheck::search :value="$search" :placeholder="I18n::t('Filter tasks…')" /></x-slot:actions>
    <x-laracheck::panel :title="I18n::t('Tasks')">
        @if ($tasks->isEmpty())
            <x-laracheck::empty :title="$search ? I18n::t('Nothing matches “:term”.', ['term' => $search]) : I18n::t('No task runs in this period')" :hint="$search ? null : I18n::t('Tasks from routes/console.php show up after the first php artisan schedule:run.')" />
        @else
            <div class="overflow-x-auto">
                <table class="data">
                    <thead><tr><th>{{ I18n::t('Task') }}</th><th>{{ I18n::t('Schedule') }}</th><th>{{ I18n::t('Last status') }}</th><th>{{ I18n::t('Last run') }}</th><th class="num">{{ I18n::t('Runs') }}</th><th class="num">{{ I18n::t('Failed') }}</th><th class="num">{{ I18n::t('Skipped') }}</th><th class="num">{{ I18n::t('Average time') }}</th></tr></thead>
                    <tbody>
                    @foreach ($tasks as $t)
                        <tr>
                            <td class="mono w-full">{{ $t->task }}</td>
                            <td class="mono whitespace-nowrap text-faint">{{ $t->expression }}</td>
                            <td><x-laracheck::status-chip :status="$lastStatus[$t->task] ?? 'finished'" /></td>
                            <td class="whitespace-nowrap text-faint">{{ Fmt::ago($t->last_run_at) }}</td>
                            <td class="num">{{ Fmt::num($t->runs) }}</td>
                            <td class="num"><x-laracheck::count :value="$t->failed" /></td>
                            <td class="num"><x-laracheck::count :value="$t->skipped" tone="warning" /></td>
                            <td class="num">{{ Fmt::ms($t->avg_ms) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-laracheck::panel>
    @if ($recent->isNotEmpty())
        <x-laracheck::panel :title="I18n::t('Recent runs')">
            <table class="data">
                <thead><tr><th>{{ I18n::t('Time') }}</th><th>{{ I18n::t('Task') }}</th><th>{{ I18n::t('Status') }}</th><th>{{ I18n::t('Exit code') }}</th><th class="num">{{ I18n::t('Duration') }}</th></tr></thead>
                <tbody>
                @foreach ($recent as $r)
                    <tr>
                        <td class="whitespace-nowrap"><a href="{{ route('laracheck.traces.show', [$r->trace_id]) }}" class="tabular-nums">{{ Fmt::time($r->occurred_at) }}</a></td>
                        <td class="mono w-full">{{ $r->task }}</td>
                        <td><x-laracheck::status-chip :status="$r->status" /></td>
                        <td class="text-faint tabular-nums">{{ $r->exit_code ?? '–' }}</td>
                        <td class="num">{{ Fmt::ms($r->duration_ms) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </x-laracheck::panel>
    @endif
</x-laracheck::layouts.app>
