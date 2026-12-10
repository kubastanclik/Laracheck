@use('Phpguard\Laracheck\Support\Fmt')
<x-laracheck::layouts.app :period="$period" :title="$method.' '.($route ?? '(bez trasy)')" crumbs="Requesty">
    <div class="grid grid-2">
        <div class="card"><div class="card-head"><h2>Requesty</h2></div><div class="card-body"><x-laracheck::chart :series="$series" label="Liczba requestów" /></div></div>
        <div class="card"><div class="card-head"><h2>p95 czasu odpowiedzi</h2></div><div class="card-body"><x-laracheck::chart :series="$p95Series" unit="ms" label="p95 czasu odpowiedzi" /></div></div>
    </div>
    <div class="row">
        @foreach ($statuses as $code => $count)<span><x-laracheck::http-status :code="$code" /> <span class="faint">{{ Fmt::num($count) }}×</span></span>@endforeach
    </div>
    <div class="card">
        <div class="card-head"><h2>Najwolniejsze requesty</h2></div>
        <table>
            <thead><tr><th>Czas</th><th>URL</th><th>Status</th><th class="num">Czas trwania</th><th class="num">Zapytania SQL</th><th class="num">Pamięć</th><th>Użytkownik</th></tr></thead>
            <tbody>
            @foreach ($slowest as $r)
                <tr>
                    <td style="white-space:nowrap"><a href="{{ route('laracheck.requests.show', [$r->id]) }}">{{ Fmt::time($r->occurred_at) }}</a></td>
                    <td class="truncate mono" style="max-width:360px">{{ $r->url }}</td>
                    <td><x-laracheck::http-status :code="$r->status_code" /></td>
                    <td class="num">{{ Fmt::ms($r->duration_ms) }}</td>
                    <td class="num">{{ $r->query_count }} <span class="faint">/ {{ Fmt::ms($r->query_ms) }}</span></td>
                    <td class="num">{{ Fmt::bytes($r->memory_peak) }}</td>
                    <td>{{ $r->user_id ?? '–' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</x-laracheck::layouts.app>
