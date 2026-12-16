@use('Phpguard\Laracheck\Support\Fmt')
<x-laracheck::layouts.app :period="$period" title="Harmonogram" :crumbs="config('app.name')">
    <x-laracheck::panel title="Zadania">
        @if ($tasks->isEmpty())
            <x-laracheck::empty title="Brak uruchomień zadań w tym okresie" hint="Zadania z routes/console.php pojawią się po pierwszym php artisan schedule:run." />
        @else
            <div class="overflow-x-auto">
                <table class="data">
                    <thead><tr><th>Zadanie</th><th>Harmonogram</th><th>Ostatni status</th><th>Ostatnio</th><th class="num">Uruchomień</th><th class="num">Nieudanych</th><th class="num">Pominiętych</th><th class="num">Średni czas</th></tr></thead>
                    <tbody>
                    @foreach ($tasks as $t)
                        <tr>
                            <td class="mono w-full">{{ $t->task }}</td>
                            <td class="mono whitespace-nowrap text-faint">{{ $t->expression }}</td>
                            <td><x-laracheck::status-chip :status="$lastStatus[$t->task] ?? 'finished'" /></td>
                            <td class="whitespace-nowrap text-faint">{{ Fmt::ago($t->last_run_at) }}</td>
                            <td class="num">{{ Fmt::num($t->runs) }}</td>
                            <td class="num"><x-laracheck::count :value="$t->failed" /></td>
                            <td class="num"><x-laracheck::count :value="$t->skipped" tone="warning" /></td>
                            <td class="num">{{ Fmt::ms($t->avg_ms) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-laracheck::panel>
    @if ($recent->isNotEmpty())
        <x-laracheck::panel title="Ostatnie uruchomienia">
            <table class="data">
                <thead><tr><th>Czas</th><th>Zadanie</th><th>Status</th><th>Kod wyjścia</th><th class="num">Czas trwania</th></tr></thead>
                <tbody>
                @foreach ($recent as $r)
                    <tr>
                        <td class="whitespace-nowrap"><a href="{{ route('laracheck.traces.show', [$r->trace_id]) }}" class="tabular-nums">{{ Fmt::time($r->occurred_at) }}</a></td>
                        <td class="mono w-full">{{ $r->task }}</td>
                        <td><x-laracheck::status-chip :status="$r->status" /></td>
                        <td class="text-faint tabular-nums">{{ $r->exit_code ?? '–' }}</td>
                        <td class="num">{{ Fmt::ms($r->duration_ms) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </x-laracheck::panel>
    @endif
</x-laracheck::layouts.app>
