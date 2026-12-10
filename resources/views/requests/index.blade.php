@use('Phpguard\Laracheck\Support\Fmt')
<x-laracheck::layouts.app :period="$period" title="Requesty">
    <div class="grid grid-3">
        <div class="card"><div class="card-head"><h2>Requesty</h2></div><div class="card-body"><x-laracheck::chart :series="$series" label="Liczba requestów" /></div></div>
        <div class="card"><div class="card-head"><h2>p95 czasu odpowiedzi</h2></div><div class="card-body"><x-laracheck::chart :series="$p95Series" unit="ms" label="p95 czasu odpowiedzi" /></div></div>
        <div class="card"><div class="card-head"><h2>Odpowiedzi 5xx</h2></div><div class="card-body"><x-laracheck::chart :series="$errorSeries" tone="critical" label="Liczba odpowiedzi 5xx" /></div></div>
    </div>

    <div class="card">
        @php $sortLink = fn ($key, $label) => '<a href="'.e(Fmt::url(['sort' => $key])).'">'.$label.($sort === $key ? ' ↓' : '').'</a>'; @endphp
        @if ($routes->isEmpty())
            <div class="empty">Brak requestów w tym okresie.</div>
        @else
            <table>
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
                        <td class="truncate"><a href="{{ route('laracheck.requests.route', ['method' => $r->method, 'route' => $r->route, 'period' => $period->key]) }}"><span class="method">{{ $r->method }}</span>{{ $r->route ?? '(bez trasy)' }}</a></td>
                        <td class="num">{{ Fmt::num($r->total) }}</td>
                        <td class="num">{{ Fmt::ms($r->avg_ms) }}</td>
                        <td class="num">{{ Fmt::ms($r->p95) }}</td>
                        <td class="num">{{ Fmt::ms($r->max_ms) }}</td>
                        <td class="num">{{ Fmt::num($r->client_errors) }}</td>
                        <td class="num">@if ($r->server_errors > 0)<span class="chip critical">{{ Fmt::num($r->server_errors) }}</span>@else 0 @endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
</x-laracheck::layouts.app>
