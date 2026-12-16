@use('Phpguard\Laracheck\Support\Fmt')
<x-laracheck::layouts.app :period="$period" title="Kolejki i joby" :crumbs="config('app.name')">
    <div class="grid gap-5 lg:grid-cols-2">
        <x-laracheck::panel title="Przetworzone joby" body><x-laracheck::chart :series="$series" label="Liczba jobów" /></x-laracheck::panel>
        <x-laracheck::panel title="Nieudane joby" body><x-laracheck::chart :series="$failedSeries" tone="critical" label="Liczba nieudanych jobów" /></x-laracheck::panel>
    </div>
    <x-laracheck::panel title="Joby">
        @if ($jobs->isEmpty())
            <x-laracheck::empty title="Brak jobów w tym okresie" hint="Joby pojawią się, gdy worker (php artisan queue:work) zacznie je przetwarzać." />
        @else
            <div class="overflow-x-auto">
                <table class="data">
                    <thead><tr><th>Job</th><th class="num">Łącznie</th><th class="num">OK</th><th class="num">Ponowione</th><th class="num">Nieudane</th><th class="num">Średnio</th><th class="num">p95</th></tr></thead>
                    <tbody>
                    @foreach ($jobs as $j)
                        <tr>
                            <td class="mono w-full">{{ $j->job }}</td>
                            <td class="num font-medium">{{ Fmt::num($j->total) }}</td>
                            <td class="num">{{ Fmt::num($j->processed) }}</td>
                            <td class="num"><x-laracheck::count :value="$j->released" tone="warning" /></td>
                            <td class="num"><x-laracheck::count :value="$j->failed" /></td>
                            <td class="num">{{ Fmt::ms($j->avg_ms) }}</td>
                            <td class="num">{{ Fmt::ms($j->p95) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-laracheck::panel>
    <x-laracheck::panel title="Ostatnie niepowodzenia">
        @if ($failures->isEmpty())
            <x-laracheck::empty title="Brak nieudanych jobów" />
        @else
            <div class="overflow-x-auto">
                <table class="data">
                    <thead><tr><th>Czas</th><th>Job</th><th>Kolejka</th><th class="num">Próba</th><th>Błąd</th></tr></thead>
                    <tbody>
                    @foreach ($failures as $f)
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('laracheck.traces.show', [$f->trace_id]) }}" class="tabular-nums">{{ Fmt::time($f->occurred_at) }}</a></td>
                            <td class="mono">{{ $f->job }}</td>
                            <td class="whitespace-nowrap text-faint">{{ $f->connection }}:{{ $f->queue }}</td>
                            <td class="num">{{ $f->attempt }}</td>
                            <td class="min-w-64 text-critical">{{ Str::limit($f->exception, 200) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-laracheck::panel>
</x-laracheck::layouts.app>
