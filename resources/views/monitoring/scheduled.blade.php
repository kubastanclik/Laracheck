@use('Phpguard\Laracheck\Support\Fmt')
<x-laracheck::layouts.app :period="$period" title="Harmonogram (cron)">
    <div class="card">
        <div class="card-head"><h2>Zadania</h2></div>
        @if ($tasks->isEmpty())
            <div class="empty">Brak uruchomień zadań w tym okresie.</div>
        @else
            <table>
                <thead><tr><th>Zadanie</th><th>Harmonogram</th><th>Ostatni status</th><th>Ostatnio</th><th class="num">Uruchomień</th><th class="num">Nieudanych</th><th class="num">Pominiętych</th><th class="num">Średni czas</th></tr></thead>
                <tbody>
                @foreach ($tasks as $t)
                    <tr>
                        <td class="mono">{{ $t->task }}</td>
                        <td class="mono faint">{{ $t->expression }}</td>
                        <td><x-laracheck::status-chip :status="$lastStatus[$t->task] ?? 'finished'" /></td>
                        <td class="faint" style="white-space:nowrap">{{ Fmt::ago($t->last_run_at) }}</td>
                        <td class="num">{{ Fmt::num($t->runs) }}</td>
                        <td class="num">{{ Fmt::num($t->failed) }}</td>
                        <td class="num">{{ Fmt::num($t->skipped) }}</td>
                        <td class="num">{{ Fmt::ms($t->avg_ms) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
    <div class="card">
        <div class="card-head"><h2>Ostatnie uruchomienia</h2></div>
        <table><tbody>
        @foreach ($recent as $r)
            <tr>
                <td style="white-space:nowrap"><a href="{{ route('laracheck.traces.show', [$r->trace_id]) }}">{{ Fmt::time($r->occurred_at) }}</a></td>
                <td class="mono">{{ $r->task }}</td>
                <td><x-laracheck::status-chip :status="$r->status" /></td>
                <td class="faint">{{ $r->exit_code !== null ? 'kod '.$r->exit_code : '' }}</td>
                <td class="num">{{ Fmt::ms($r->duration_ms) }}</td>
            </tr>
        @endforeach
        </tbody></table>
    </div>
</x-laracheck::layouts.app>
