@use('Phpguard\Laracheck\Support\Fmt')
<x-laracheck::layouts.app :period="$period" title="Wychodzące HTTP">
    <div class="card"><div class="card-head"><h2>Wywołania zewnętrznych API</h2></div><div class="card-body"><x-laracheck::chart :series="$series" label="Liczba wychodzących requestów" /></div></div>
    <div class="card">
        <div class="card-head"><h2>Hosty</h2></div>
        @if ($hosts->isEmpty())
            <div class="empty">Brak wychodzących requestów w tym okresie.</div>
        @else
            <table>
                <thead><tr><th>Host</th><th class="num">Liczba</th><th class="num">Błędy</th><th class="num">Średnio</th><th class="num">p95</th></tr></thead>
                <tbody>
                @foreach ($hosts as $h)
                    <tr>
                        <td class="mono">{{ $h->host }}</td>
                        <td class="num">{{ Fmt::num($h->total) }}</td>
                        <td class="num">@if ($h->failed > 0)<span class="chip critical">{{ Fmt::num($h->failed) }}</span>@else 0 @endif</td>
                        <td class="num">{{ Fmt::ms($h->avg_ms) }}</td>
                        <td class="num">{{ Fmt::ms($h->p95) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
    <div class="card">
        <div class="card-head"><h2>Najwolniejsze wywołania</h2></div>
        <table><tbody>
        @foreach ($slowest as $o)
            <tr>
                <td style="white-space:nowrap"><a href="{{ route('laracheck.traces.show', [$o->trace_id]) }}">{{ Fmt::time($o->occurred_at) }}</a></td>
                <td class="mono truncate"><span class="method">{{ $o->method }}</span>{{ $o->url }}</td>
                <td>@if ($o->status_code)<x-laracheck::http-status :code="$o->status_code" />@else<span class="chip critical">błąd połączenia</span>@endif</td>
                <td class="num">{{ Fmt::ms($o->duration_ms) }}</td>
            </tr>
        @endforeach
        </tbody></table>
    </div>
</x-laracheck::layouts.app>
