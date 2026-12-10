@use('Phpguard\Laracheck\Support\Fmt')
<x-laracheck::layouts.app :period="$period" title="Kolejki i joby">
    <div class="grid grid-2">
        <div class="card"><div class="card-head"><h2>Przetworzone joby</h2></div><div class="card-body"><x-laracheck::chart :series="$series" label="Liczba jobów" /></div></div>
        <div class="card"><div class="card-head"><h2>Nieudane joby</h2></div><div class="card-body"><x-laracheck::chart :series="$failedSeries" tone="critical" label="Liczba nieudanych jobów" /></div></div>
    </div>
    <div class="card">
        <div class="card-head"><h2>Joby</h2></div>
        @if ($jobs->isEmpty())
            <div class="empty">Brak jobów w tym okresie.</div>
        @else
            <table>
                <thead><tr><th>Job</th><th class="num">Łącznie</th><th class="num">OK</th><th class="num">Ponowione</th><th class="num">Nieudane</th><th class="num">Średnio</th><th class="num">p95</th></tr></thead>
                <tbody>
                @foreach ($jobs as $j)
                    <tr>
                        <td class="mono">{{ $j->job }}</td>
                        <td class="num">{{ Fmt::num($j->total) }}</td>
                        <td class="num">{{ Fmt::num($j->processed) }}</td>
                        <td class="num">{{ Fmt::num($j->released) }}</td>
                        <td class="num">@if ($j->failed > 0)<span class="chip critical">{{ Fmt::num($j->failed) }}</span>@else 0 @endif</td>
                        <td class="num">{{ Fmt::ms($j->avg_ms) }}</td>
                        <td class="num">{{ Fmt::ms($j->p95) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
    <div class="card">
        <div class="card-head"><h2>Ostatnie niepowodzenia</h2></div>
        @if ($failures->isEmpty())
            <div class="empty">Brak nieudanych jobów.</div>
        @else
            <table>
                <thead><tr><th>Czas</th><th>Job</th><th>Kolejka</th><th class="num">Próba</th><th>Błąd</th></tr></thead>
                <tbody>
                @foreach ($failures as $f)
                    <tr>
                        <td style="white-space:nowrap"><a href="{{ route('laracheck.traces.show', [$f->trace_id]) }}">{{ Fmt::time($f->occurred_at) }}</a></td>
                        <td class="mono">{{ $f->job }}</td>
                        <td>{{ $f->connection }}:{{ $f->queue }}</td>
                        <td class="num">{{ $f->attempt }}</td>
                        <td class="muted">{{ Str::limit($f->exception, 200) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
</x-laracheck::layouts.app>
