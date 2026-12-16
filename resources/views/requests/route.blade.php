@use('Phpguard\Laracheck\Support\Fmt')
<x-laracheck::layouts.app :period="$period" :title="$method.' '.($route ?? '(bez trasy)')" crumbs="Requesty">
    <x-slot:actions>
        <div class="flex flex-wrap gap-1.5">
            @foreach ($statuses as $code => $count)<span class="inline-flex items-center gap-1"><x-laracheck::http-status :code="$code" /><span class="text-xs text-faint tabular-nums">{{ Fmt::num($count) }}×</span></span>@endforeach
        </div>
    </x-slot:actions>
    <div class="grid gap-5 lg:grid-cols-2">
        <x-laracheck::panel title="Requesty" body><x-laracheck::chart :series="$series" label="Liczba requestów" /></x-laracheck::panel>
        <x-laracheck::panel title="p95 czasu odpowiedzi" body><x-laracheck::chart :series="$p95Series" unit="ms" label="p95 czasu odpowiedzi" /></x-laracheck::panel>
    </div>
    <x-laracheck::panel title="Najwolniejsze requesty" sub="kliknij, żeby zobaczyć zapytania SQL i wywołania HTTP">
        <div class="overflow-x-auto">
            <table class="data">
                <thead><tr><th>Czas</th><th>URL</th><th>Status</th><th class="num">Czas trwania</th><th class="num">SQL</th><th class="num">Pamięć</th><th>Użytkownik</th></tr></thead>
                <tbody>
                @foreach ($slowest as $r)
                    <tr>
                        <td class="whitespace-nowrap"><a href="{{ route('laracheck.requests.show', [$r->id]) }}" class="tabular-nums">{{ Fmt::time($r->occurred_at) }}</a></td>
                        <td class="mono max-w-0 w-full truncate text-muted">{{ $r->url }}</td>
                        <td><x-laracheck::http-status :code="$r->status_code" /></td>
                        <td class="num font-medium">{{ Fmt::ms($r->duration_ms) }}</td>
                        <td class="num">{{ $r->query_count }} <span class="text-faint">/ {{ Fmt::ms($r->query_ms) }}</span></td>
                        <td class="num text-faint">{{ Fmt::bytes($r->memory_peak) }}</td>
                        <td class="text-faint">{{ $r->user_id ?? '–' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </x-laracheck::panel>
</x-laracheck::layouts.app>
