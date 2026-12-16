@use('Phpguard\Laracheck\Support\Fmt')
<x-laracheck::layouts.app :period="$period" title="Zapytanie SQL" crumbs="Zapytania SQL">
    <x-laracheck::panel body><pre class="block-code sql">{{ $sample->statement }}</pre></x-laracheck::panel>
    <x-laracheck::panel title="Wykonania w czasie" body><x-laracheck::chart :series="$series" label="Liczba wykonań zapytania" /></x-laracheck::panel>
    <div class="grid gap-5 lg:grid-cols-2">
        <x-laracheck::panel title="Miejsca w kodzie">
            <table class="data">
                <thead><tr><th>Plik</th><th class="num">Wykonań</th><th class="num">Średnio</th></tr></thead>
                <tbody>
                @foreach ($locations as $l)
                    <tr><td class="mono w-full">{{ $l->location ?? '(nieznane)' }}</td><td class="num">{{ Fmt::num($l->total) }}</td><td class="num">{{ Fmt::ms($l->avg_ms) }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </x-laracheck::panel>
        <x-laracheck::panel title="Najwolniejsze wykonania">
            <table class="data">
                <thead><tr><th>Czas</th><th class="num">Czas trwania</th></tr></thead>
                <tbody>
                @foreach ($slowest as $q)
                    <tr><td class="w-full"><a href="{{ route('laracheck.traces.show', [$q->trace_id]) }}" class="tabular-nums">{{ Fmt::time($q->occurred_at) }}</a></td><td class="num font-medium">{{ Fmt::ms($q->duration_ms) }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </x-laracheck::panel>
    </div>
</x-laracheck::layouts.app>
