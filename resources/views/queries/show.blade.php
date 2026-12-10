@use('Phpguard\Laracheck\Support\Fmt')
<x-laracheck::layouts.app :period="$period" title="Zapytanie SQL" crumbs="Zapytania SQL">
    <div class="card"><div class="card-body"><pre class="block sql">{{ $sample->statement }}</pre></div></div>
    <div class="card"><div class="card-head"><h2>Wykonania w czasie</h2></div><div class="card-body"><x-laracheck::chart :series="$series" label="Liczba wykonań zapytania" /></div></div>
    <div class="grid grid-2">
        <div class="card">
            <div class="card-head"><h2>Miejsca w kodzie</h2></div>
            <table><tbody>
            @foreach ($locations as $l)
                <tr><td class="mono">{{ $l->location ?? '(nieznane)' }}</td><td class="num">{{ Fmt::num($l->total) }}×</td><td class="num">{{ Fmt::ms($l->avg_ms) }}</td></tr>
            @endforeach
            </tbody></table>
        </div>
        <div class="card">
            <div class="card-head"><h2>Najwolniejsze wykonania</h2></div>
            <table><tbody>
            @foreach ($slowest as $q)
                <tr><td><a href="{{ route('laracheck.traces.show', [$q->trace_id]) }}">{{ Fmt::time($q->occurred_at) }}</a></td><td class="num">{{ Fmt::ms($q->duration_ms) }}</td></tr>
            @endforeach
            </tbody></table>
        </div>
    </div>
</x-laracheck::layouts.app>
