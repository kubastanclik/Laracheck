@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Support\I18n')
<x-laracheck::layouts.app :period="$period" :title="I18n::t('Outgoing HTTP')" :crumbs="config('app.name')">
    <x-slot:actions><x-laracheck::search :value="$search" :placeholder="I18n::t('Filter by host or URL…')" /></x-slot:actions>
    <x-laracheck::panel :title="I18n::t('Calls to external APIs')" body><x-laracheck::chart :series="$series" :label="I18n::t('Number of outgoing requests')" /></x-laracheck::panel>
    <x-laracheck::panel :title="I18n::t('Hosts')">
        @if ($hosts->isEmpty())
            <x-laracheck::empty :title="$search ? I18n::t('Nothing matches “:term”.', ['term' => $search]) : I18n::t('No outgoing requests in this period')" :hint="$search ? null : I18n::t('Calls made with Laravel\'s HTTP client (Http::get, Http::post…) are recorded.')" />
        @else
            <table class="data">
                <thead><tr><th>Host</th><th class="num">{{ I18n::t('Count') }}</th><th class="num">{{ I18n::t('Failed') }}</th><th class="num">{{ I18n::t('Average') }}</th><th class="num">p95</th></tr></thead>
                <tbody>
                @foreach ($hosts as $h)
                    <tr>
                        <td class="mono w-full">{{ $h->host }}</td>
                        <td class="num font-medium">{{ Fmt::num($h->total) }}</td>
                        <td class="num"><x-laracheck::count :value="$h->failed" /></td>
                        <td class="num">{{ Fmt::ms($h->avg_ms) }}</td>
                        <td class="num">{{ Fmt::ms($h->p95) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </x-laracheck::panel>
    @if ($slowest->isNotEmpty())
        <x-laracheck::panel :title="I18n::t('Slowest calls')">
            <div class="overflow-x-auto">
                <table class="data">
                    <thead><tr><th>{{ I18n::t('Time') }}</th><th>URL</th><th>{{ I18n::t('Status') }}</th><th class="num">{{ I18n::t('Duration') }}</th></tr></thead>
                    <tbody>
                    @foreach ($slowest as $o)
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('laracheck.traces.show', [$o->trace_id]) }}" class="tabular-nums">{{ Fmt::time($o->occurred_at) }}</a></td>
                            <td class="mono max-w-0 w-full truncate text-muted"><span class="method">{{ $o->method }}</span>{{ $o->url }}</td>
                            <td>@if ($o->status_code)<x-laracheck::http-status :code="$o->status_code" />@else<span class="chip chip-critical">{{ I18n::t('connection error') }}</span>@endif</td>
                            <td class="num font-medium">{{ Fmt::ms($o->duration_ms) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </x-laracheck::panel>
    @endif
</x-laracheck::layouts.app>
