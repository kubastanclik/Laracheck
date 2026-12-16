@use('Phpguard\Laracheck\Support\Fmt')
<x-laracheck::layouts.app :period="$period" title="Wychodzące HTTP" :crumbs="config('app.name')">
    <x-laracheck::panel title="Wywołania zewnętrznych API" body><x-laracheck::chart :series="$series" label="Liczba wychodzących requestów" /></x-laracheck::panel>
    <x-laracheck::panel title="Hosty">
        @if ($hosts->isEmpty())
            <x-laracheck::empty title="Brak wychodzących requestów w tym okresie" hint="Rejestrowane są wywołania przez klienta HTTP Laravela (Http::get, Http::post…)." />
        @else
            <table class="data">
                <thead><tr><th>Host</th><th class="num">Liczba</th><th class="num">Błędy</th><th class="num">Średnio</th><th class="num">p95</th></tr></thead>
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
        <x-laracheck::panel title="Najwolniejsze wywołania">
            <div class="overflow-x-auto">
                <table class="data">
                    <thead><tr><th>Czas</th><th>URL</th><th>Status</th><th class="num">Czas trwania</th></tr></thead>
                    <tbody>
                    @foreach ($slowest as $o)
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('laracheck.traces.show', [$o->trace_id]) }}" class="tabular-nums">{{ Fmt::time($o->occurred_at) }}</a></td>
                            <td class="mono max-w-0 w-full truncate text-muted"><span class="method">{{ $o->method }}</span>{{ $o->url }}</td>
                            <td>@if ($o->status_code)<x-laracheck::http-status :code="$o->status_code" />@else<span class="chip chip-critical">błąd połączenia</span>@endif</td>
                            <td class="num font-medium">{{ Fmt::ms($o->duration_ms) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </x-laracheck::panel>
    @endif
</x-laracheck::layouts.app>
