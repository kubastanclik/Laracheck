@use('Phpguard\Laracheck\Support\Fmt')
<x-laracheck::layouts.app :period="$period" title="Przegląd">
    <div class="tiles">
        <x-laracheck::tile label="Requesty" :value="Fmt::num($stats['requests'])" />
        <x-laracheck::tile label="Średni czas" :value="Fmt::ms($stats['avg_ms'])" />
        <x-laracheck::tile label="p95 czasu" :value="Fmt::ms($stats['p95_ms'])" />
        <x-laracheck::tile label="Odpowiedzi 5xx" :value="Fmt::num($stats['server_errors'])" :bad="$stats['server_errors'] > 0" />
        <x-laracheck::tile label="Wyjątki" :value="Fmt::num($stats['exceptions'])" :bad="$stats['exceptions'] > 0" />
        <x-laracheck::tile label="Nieudane joby" :value="Fmt::num($stats['failed_jobs'])" :bad="$stats['failed_jobs'] > 0" />
        <x-laracheck::tile label="Nieudane zadania crona" :value="Fmt::num($stats['failed_tasks'])" :bad="$stats['failed_tasks'] > 0" />
    </div>

    <div class="grid grid-3">
        <div class="card"><div class="card-head"><h2>Requesty</h2></div><div class="card-body"><x-laracheck::chart :series="$requestSeries" label="Liczba requestów w czasie" /></div></div>
        <div class="card"><div class="card-head"><h2>p95 czasu odpowiedzi</h2></div><div class="card-body"><x-laracheck::chart :series="$durationSeries" unit="ms" label="p95 czasu odpowiedzi w czasie" /></div></div>
        <div class="card"><div class="card-head"><h2>Wyjątki</h2></div><div class="card-body"><x-laracheck::chart :series="$exceptionSeries" tone="critical" label="Liczba wyjątków w czasie" /></div></div>
    </div>

    <div class="grid grid-2">
        <div class="card">
            <div class="card-head"><h2>Aktywne błędy</h2><a href="{{ route('laracheck.issues.index') }}" class="sub">wszystkie →</a></div>
            @forelse ($issues as $issue)
                @if ($loop->first)<table><tbody>@endif
                <tr>
                    <td>
                        <a href="{{ route('laracheck.issues.show', [$issue]) }}"><strong>{{ class_basename($issue->exception_class) }}</strong></a>
                        <div class="faint truncate">{{ $issue->message }}</div>
                    </td>
                    <td class="num">{{ Fmt::num($issue->events_count) }}×<div class="faint">{{ Fmt::ago($issue->last_seen_at) }}</div></td>
                </tr>
                @if ($loop->last)</tbody></table>@endif
            @empty
                <div class="empty">Brak nierozwiązanych błędów w tym okresie.</div>
            @endforelse
        </div>
        <div class="card">
            <div class="card-head"><h2>Najwolniejsze endpointy (p95)</h2><a href="{{ route('laracheck.requests.index', ['sort' => 'p95']) }}" class="sub">wszystkie →</a></div>
            @forelse ($slowRoutes as $r)
                @if ($loop->first)<table><tbody>@endif
                <tr>
                    <td class="truncate"><a href="{{ route('laracheck.requests.route', ['method' => $r->method, 'route' => $r->route, 'period' => $period->key]) }}"><span class="method">{{ $r->method }}</span>{{ $r->route ?? '(bez trasy)' }}</a></td>
                    <td class="num">{{ Fmt::ms($r->p95) }}</td>
                    <td class="num faint">{{ Fmt::num($r->total) }}</td>
                </tr>
                @if ($loop->last)</tbody></table>@endif
            @empty
                <div class="empty">Brak requestów w tym okresie.</div>
            @endforelse
        </div>
    </div>
</x-laracheck::layouts.app>
