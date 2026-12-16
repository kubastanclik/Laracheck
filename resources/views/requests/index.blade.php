@use('Phpguard\Laracheck\Support\Fmt')
@php $sortLink = fn ($key, $label) => '<a href="'.e(Fmt::url(['sort' => $key])).'"'.($sort === $key ? ' class="!text-ink"' : '').'>'.$label.($sort === $key ? ' ↓' : '').'</a>'; @endphp
<x-laracheck::layouts.app :period="$period" title="Requesty" :crumbs="config('app.name')">
    <div class="grid gap-5 lg:grid-cols-3">
        <x-laracheck::panel title="Requesty" body><x-laracheck::chart :series="$series" label="Liczba requestów" /></x-laracheck::panel>
        <x-laracheck::panel title="p95 czasu odpowiedzi" body><x-laracheck::chart :series="$p95Series" unit="ms" label="p95 czasu odpowiedzi" /></x-laracheck::panel>
        <x-laracheck::panel title="Odpowiedzi 5xx" body><x-laracheck::chart :series="$errorSeries" tone="critical" label="Liczba odpowiedzi 5xx" /></x-laracheck::panel>
    </div>

    <x-laracheck::panel title="Endpointy">
        @if ($routes->isEmpty())
            <x-laracheck::empty title="Brak requestów w tym okresie" hint="Dane pojawią się po pierwszych wejściach na stronę." />
        @else
            <div class="overflow-x-auto">
                <table class="data">
                    <thead><tr>
                        <th>Endpoint</th>
                        <th class="num">{!! $sortLink('total', 'Liczba') !!}</th>
                        <th class="num">{!! $sortLink('avg_ms', 'Średnio') !!}</th>
                        <th class="num">{!! $sortLink('p95', 'p95') !!}</th>
                        <th class="num">Maks.</th>
                        <th class="num">4xx</th>
                        <th class="num">{!! $sortLink('server_errors', '5xx') !!}</th>
                    </tr></thead>
                    <tbody>
                    @foreach ($routes as $r)
                        <tr>
                            <td class="max-w-0 w-full truncate"><a href="{{ route('laracheck.requests.route', ['method' => $r->method, 'route' => $r->route, 'period' => $period->key]) }}" class="no-underline"><span class="method">{{ $r->method }}</span>{{ $r->route ?? '(bez trasy)' }}</a></td>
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
