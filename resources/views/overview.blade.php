@use('Phpguard\Laracheck\Support\Fmt')
<x-laracheck::layouts.app :period="$period" title="Przegląd" :crumbs="config('app.name')">
    <x-laracheck::tiles>
        <x-laracheck::tile label="Requesty" :value="Fmt::num($stats['requests'])" />
        <x-laracheck::tile label="Średni czas" :value="Fmt::ms($stats['avg_ms'])" />
        <x-laracheck::tile label="p95 czasu" :value="Fmt::ms($stats['p95_ms'])" />
        <x-laracheck::tile label="Odpowiedzi 5xx" :value="Fmt::num($stats['server_errors'])" :bad="$stats['server_errors'] > 0" />
        <x-laracheck::tile label="Wyjątki" :value="Fmt::num($stats['exceptions'])" :bad="$stats['exceptions'] > 0" />
        <x-laracheck::tile label="Nieudane joby" :value="Fmt::num($stats['failed_jobs'])" :bad="$stats['failed_jobs'] > 0" />
        <x-laracheck::tile label="Nieudany cron" :value="Fmt::num($stats['failed_tasks'])" :bad="$stats['failed_tasks'] > 0" />
    </x-laracheck::tiles>

    <div class="grid gap-5 lg:grid-cols-3">
        <x-laracheck::panel title="Requesty" body><x-laracheck::chart :series="$requestSeries" label="Liczba requestów w czasie" /></x-laracheck::panel>
        <x-laracheck::panel title="p95 czasu odpowiedzi" body><x-laracheck::chart :series="$durationSeries" unit="ms" label="p95 czasu odpowiedzi w czasie" /></x-laracheck::panel>
        <x-laracheck::panel title="Wyjątki" body><x-laracheck::chart :series="$exceptionSeries" tone="critical" label="Liczba wyjątków w czasie" /></x-laracheck::panel>
    </div>

    <div class="grid gap-5 lg:grid-cols-2">
        <x-laracheck::panel title="Aktywne błędy">
            <x-slot:aside><a href="{{ route('laracheck.issues.index') }}" class="text-faint no-underline hover:text-ink">Wszystkie →</a></x-slot:aside>
            @forelse ($issues as $issue)
                <a href="{{ route('laracheck.issues.show', [$issue]) }}" class="flex items-start justify-between gap-4 border-b border-line-soft px-5 py-3 no-underline transition last:border-0 hover:bg-sunken/50 hover:text-ink">
                    <div class="min-w-0">
                        <div class="truncate font-medium">{{ class_basename($issue->exception_class) }}</div>
                        <div class="truncate text-[13px] text-muted">{{ $issue->message }}</div>
                    </div>
                    <div class="shrink-0 text-right">
                        <div class="font-medium tabular-nums">{{ Fmt::num($issue->events_count) }}×</div>
                        <div class="text-xs text-faint">{{ Fmt::ago($issue->last_seen_at) }}</div>
                    </div>
                </a>
            @empty
                <x-laracheck::empty title="Brak nierozwiązanych błędów" hint="W wybranym okresie nic nowego się nie wysypało." />
            @endforelse
        </x-laracheck::panel>

        <x-laracheck::panel title="Najwolniejsze endpointy" sub="p95">
            <x-slot:aside><a href="{{ route('laracheck.requests.index', ['sort' => 'p95']) }}" class="text-faint no-underline hover:text-ink">Wszystkie →</a></x-slot:aside>
            @if ($slowRoutes->isEmpty())
                <x-laracheck::empty title="Brak requestów w tym okresie" />
            @else
                <table class="data">
                    <thead><tr><th>Endpoint</th><th class="num">p95</th><th class="num">Liczba</th></tr></thead>
                    <tbody>
                    @foreach ($slowRoutes as $r)
                        <tr>
                            <td class="max-w-0 truncate"><a href="{{ route('laracheck.requests.route', ['method' => $r->method, 'route' => $r->route, 'period' => $period->key]) }}" class="no-underline"><span class="method">{{ $r->method }}</span>{{ $r->route ?? '(bez trasy)' }}</a></td>
                            <td class="num font-medium">{{ Fmt::ms($r->p95) }}</td>
                            <td class="num text-faint">{{ Fmt::num($r->total) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </x-laracheck::panel>
    </div>
</x-laracheck::layouts.app>
