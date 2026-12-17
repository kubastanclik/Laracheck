@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Support\I18n')
@use('Phpguard\Laracheck\Recorder')
<x-laracheck::layouts.app :period="$period" :title="I18n::t('Logs')" :crumbs="config('app.name')">
    <x-slot:actions><x-laracheck::search :value="$search" :placeholder="I18n::t('Search messages and context…')" /></x-slot:actions>

    <nav class="segmented flex-wrap" aria-label="{{ I18n::t('Minimum level') }}">
        <a href="{{ Fmt::url(['level' => null, 'page' => null]) }}" class="{{ $level === null ? 'on' : '' }}">{{ I18n::t('All levels') }} <span class="ml-1 tabular-nums opacity-60">{{ Fmt::num($counts->sum()) }}</span></a>
        @foreach (['info', 'warning', 'error', 'critical'] as $key)
            <a href="{{ Fmt::url(['level' => $key, 'page' => null]) }}" class="{{ $level === $key ? 'on' : '' }}">{{ $key }}+</a>
        @endforeach
    </nav>

    <x-laracheck::panel :title="I18n::t('Warnings and errors')" body><x-laracheck::chart :series="$series" tone="critical" :label="I18n::t('Warnings and errors over time')" /></x-laracheck::panel>

    <x-laracheck::panel>
        @if ($logs->isEmpty())
            <x-laracheck::empty :title="$search ? I18n::t('Nothing matches “:term”.', ['term' => $search]) : I18n::t('No logs in this period')"
                :hint="$search ? null : I18n::t('Everything written with Log:: from :level up shows here (LARACHECK_LOG_LEVEL).', ['level' => config('laracheck.logs.level', 'info')])" />
        @else
            <table class="data">
                <thead><tr><th>{{ I18n::t('Time') }}</th><th>{{ I18n::t('Level') }}</th><th>{{ I18n::t('Message') }}</th><th></th></tr></thead>
                <tbody>
                @foreach ($logs as $log)
                    <tr>
                        <td class="whitespace-nowrap text-faint tabular-nums">{{ Fmt::time($log->occurred_at) }}</td>
                        <td><x-laracheck::log-level :level="$log->level" /></td>
                        <td class="w-full max-w-0">
                            @if ($log->context)
                                <details class="log-entry">
                                    <summary class="mono break-words">{{ $log->message }}</summary>
                                    <pre class="block-code mt-2">{{ json_encode(json_decode($log->context, true), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: $log->context }}</pre>
                                </details>
                            @else
                                <span class="mono break-words">{{ $log->message }}</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap"><a href="{{ route('laracheck.traces.show', $log->trace_id) }}" class="text-xs text-faint no-underline hover:text-ink">trace →</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </x-laracheck::panel>
    {{ $logs->links('laracheck::pagination') }}
</x-laracheck::layouts.app>
