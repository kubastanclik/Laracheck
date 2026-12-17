@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Support\I18n')
@use('Phpguard\Laracheck\Support\Highlighter')
<x-laracheck::layouts.app :period="$period" :title="I18n::t('SQL query')" :crumbs="I18n::t('SQL queries')">
    <x-laracheck::panel body><pre class="block-code sql">{!! Highlighter::sql($sample->statement) !!}</pre></x-laracheck::panel>
    <x-laracheck::panel :title="I18n::t('Executions over time')" body><x-laracheck::chart :series="$series" :label="I18n::t('Number of executions')" /></x-laracheck::panel>
    <div class="grid gap-5 lg:grid-cols-2">
        <x-laracheck::panel :title="I18n::t('Places in your code')">
            <table class="data">
                <thead><tr><th>{{ I18n::t('File') }}</th><th class="num">{{ I18n::t('Executions') }}</th><th class="num">{{ I18n::t('Average') }}</th></tr></thead>
                <tbody>
                @foreach ($locations as $l)
                    <tr><td class="mono w-full">@if ($l->location)<x-laracheck::location :value="$l->location" />@else{{ I18n::t('(unknown)') }}@endif</td><td class="num">{{ Fmt::num($l->total) }}</td><td class="num">{{ Fmt::ms($l->avg_ms) }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </x-laracheck::panel>
        <x-laracheck::panel :title="I18n::t('Slowest executions')">
            <table class="data">
                <thead><tr><th>{{ I18n::t('Time') }}</th><th class="num">{{ I18n::t('Duration') }}</th></tr></thead>
                <tbody>
                @foreach ($slowest as $q)
                    <tr><td class="w-full"><a href="{{ route('laracheck.traces.show', [$q->trace_id]) }}" class="tabular-nums">{{ Fmt::time($q->occurred_at) }}</a></td><td class="num font-medium">{{ Fmt::ms($q->duration_ms) }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </x-laracheck::panel>
    </div>
</x-laracheck::layouts.app>
