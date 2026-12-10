@use('Phpguard\Laracheck\Support\Fmt')
<x-laracheck::layouts.app :period="$period" title="Zapytania SQL">
    <div class="card">
        <div class="card-head"><h2>Podejrzenia N+1 <span class="sub">· to samo zapytanie wykonane ≥ {{ config('laracheck.n_plus_one_threshold') }}× w jednym requeście lub jobie</span></h2></div>
        @if ($nPlusOne->isEmpty())
            <div class="empty">Nie wykryto problemów N+1 w tym okresie.</div>
        @else
            <table>
                <thead><tr><th>Zapytanie</th><th class="num">Dotkniętych requestów</th><th class="num">Maks. powtórzeń</th><th></th></tr></thead>
                <tbody>
                @foreach ($nPlusOne as $n)
                    <tr>
                        <td><span class="chip warning">N+1</span> <a href="{{ route('laracheck.queries.show', [$n->sql_hash, 'period' => $period->key]) }}" class="sql">{{ Str::limit($sql[$n->sql_hash]->statement ?? '', 300) }}</a>
                            <div class="faint">{{ $sql[$n->sql_hash]->location ?? '' }}</div></td>
                        <td class="num">{{ Fmt::num($n->traces) }}</td>
                        <td class="num">{{ Fmt::num($n->max_repeats) }}</td>
                        <td><a href="{{ route('laracheck.traces.show', [$n->example_trace]) }}" class="faint">przykład →</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="card">
        @php $sortLink = fn ($key, $label) => '<a href="'.e(Fmt::url(['sort' => $key])).'">'.$label.($sort === $key ? ' ↓' : '').'</a>'; @endphp
        <div class="card-head"><h2>Wszystkie zapytania</h2></div>
        @if ($queries->isEmpty())
            <div class="empty">Brak zapytań w tym okresie.</div>
        @else
            <table>
                <thead><tr>
                    <th>Zapytanie</th>
                    <th class="num">{!! $sortLink('total', 'Liczba') !!}</th>
                    <th class="num">{!! $sortLink('total_ms', 'Łączny czas') !!}</th>
                    <th class="num">Średnio</th>
                    <th class="num">{!! $sortLink('p95', 'p95') !!}</th>
                    <th class="num">{!! $sortLink('max_ms', 'Maks.') !!}</th>
                </tr></thead>
                <tbody>
                @foreach ($queries as $q)
                    <tr>
                        <td><a href="{{ route('laracheck.queries.show', [$q->sql_hash, 'period' => $period->key]) }}" class="sql">{{ Str::limit($q->statement, 300) }}</a><div class="faint">{{ $q->connection_name }}</div></td>
                        <td class="num">{{ Fmt::num($q->total) }}</td>
                        <td class="num">{{ Fmt::ms($q->total_ms) }}</td>
                        <td class="num">{{ Fmt::ms($q->avg_ms) }}</td>
                        <td class="num">{{ Fmt::ms($q->p95) }}</td>
                        <td class="num">{{ Fmt::ms($q->max_ms) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
</x-laracheck::layouts.app>
