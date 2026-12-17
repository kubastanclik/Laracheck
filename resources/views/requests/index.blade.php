@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Support\I18n')
@php $sortLink = fn ($key, $label) => '<a href="'.e(Fmt::url(['sort' => $key])).'"'.($sort === $key ? ' class="!text-ink"' : '').'>'.e($label).($sort === $key ? ' ↓' : '').'</a>'; @endphp
<x-laracheck::layouts.app :period="$period" :title="I18n::t('Requests')" :crumbs="config('app.name')">
    <x-slot:actions><x-laracheck::search :value="$search" :placeholder="I18n::t('Filter routes…')" /></x-slot:actions>
    <div class="grid gap-5 lg:grid-cols-3">
        <x-laracheck::panel :title="I18n::t('Requests')" body><x-laracheck::chart :series="$series" :label="I18n::t('Number of requests')" /></x-laracheck::panel>
        <x-laracheck::panel :title="I18n::t('p95 response time')" body><x-laracheck::chart :series="$p95Series" unit="ms" :label="I18n::t('p95 response time')" /></x-laracheck::panel>
        <x-laracheck::panel :title="I18n::t('5xx responses')" body><x-laracheck::chart :series="$errorSeries" tone="critical" :label="I18n::t('Number of 5xx responses')" /></x-laracheck::panel>
    </div>

    <x-laracheck::panel :title="I18n::t('Endpoints')">
        @if ($routes->isEmpty())
            <x-laracheck::empty :title="$search ? I18n::t('Nothing matches “:term”.', ['term' => $search]) : I18n::t('No requests in this period')" :hint="$search ? null : I18n::t('Data shows up after the first visits to your app.')" />
        @else
            <div class="overflow-x-auto">
                <table class="data">
                    <thead><tr>
                        <th>{{ I18n::t('Endpoint') }}</th>
                        <th class="num">{!! $sortLink('total', I18n::t('Count')) !!}</th>
                        <th class="num">{!! $sortLink('avg_ms', I18n::t('Average')) !!}</th>
                        <th class="num">{!! $sortLink('p95', 'p95') !!}</th>
                        <th class="num">{{ I18n::t('Max') }}</th>
                        <th class="num">4xx</th>
                        <th class="num">{!! $sortLink('server_errors', '5xx') !!}</th>
                    </tr></thead>
                    <tbody>
                    @foreach ($routes as $r)
                        <tr>
                            <td class="max-w-0 w-full truncate"><a href="{{ route('laracheck.requests.route', ['method' => $r->method, 'route' => $r->route, 'period' => $period->key]) }}" class="no-underline"><span class="method">{{ $r->method }}</span>{{ $r->route ?? I18n::t('(no route)') }}</a></td>
                            <td class="num">{{ Fmt::num($r->total) }}</td>
                            <td class="num">{{ Fmt::ms($r->avg_ms) }}</td>
                            <td class="num font-medium">{{ Fmt::ms($r->p95) }}</td>
                            <td class="num text-faint">{{ Fmt::ms($r->max_ms) }}</td>
                            <td class="num"><x-laracheck::count :value="$r->client_errors" tone="warning" /></td>
                            <td class="num"><x-laracheck::count :value="$r->server_errors" /></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-laracheck::panel>
</x-laracheck::layouts.app>
