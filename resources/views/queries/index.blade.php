@use('Phpguard\Laracheck\Support\Fmt')
@php $sortLink = fn ($key, $label) => '<a href="'.e(Fmt::url(['sort' => $key])).'"'.($sort === $key ? ' class="!text-ink"' : '').'>'.$label.($sort === $key ? ' ↓' : '').'</a>'; @endphp
<x-laracheck::layouts.app :period="$period" title="Zapytania SQL" :crumbs="config('app.name')">
    <x-laracheck::panel title="Podejrzenia N+1" :sub="'to samo zapytanie ≥ '.config('laracheck.n_plus_one_threshold').'× w jednym requeście lub jobie'">
        @if ($nPlusOne->isEmpty())
            <x-laracheck::empty title="Nie wykryto problemów N+1" hint="Żadne zapytanie nie powtarzało się podejrzanie często w pojedynczym requeście." />
        @else
            <table class="data">
                <thead><tr><th>Zapytanie</th><th class="num">Requestów</th><th class="num">Maks. powtórzeń</th><th></th></tr></thead>
                <tbody>
                @foreach ($nPlusOne as $n)
                    <tr>
                        <td class="w-full">
                            <a href="{{ route('laracheck.queries.show', [$n->sql_hash, 'period' => $period->key]) }}" class="sql no-underline">{{ Str::limit($sql[$n->sql_hash]->statement ?? '', 300) }}</a>
                            <div class="mt-0.5 flex items-center gap-2 text-xs text-faint"><span class="chip chip-warning">N+1</span>{{ $sql[$n->sql_hash]->location ?? '' }}</div>
                        </td>
                        <td class="num">{{ Fmt::num($n->traces) }}</td>
                        <td class="num font-medium text-warning">{{ Fmt::num($n->max_repeats) }}×</td>
                        <td class="whitespace-nowrap"><a href="{{ route('laracheck.traces.show', [$n->example_trace]) }}" class="text-xs text-faint no-underline hover:text-ink">Przykład →</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </x-laracheck::panel>

    <x-laracheck::panel title="Wszystkie zapytania" sub="pogrupowane po treści, bez wartości parametrów">
        @if ($queries->isEmpty())
            <x-laracheck::empty title="Brak zapytań w tym okresie" />
        @else
            <div class="overflow-x-auto">
                <table class="data">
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
                            <td class="w-full min-w-80"><a href="{{ route('laracheck.queries.show', [$q->sql_hash, 'period' => $period->key]) }}" class="sql no-underline">{{ Str::limit($q->statement, 300) }}</a><div class="mt-0.5 text-xs text-faint">{{ $q->connection_name }}</div></td>
                            <td class="num">{{ Fmt::num($q->total) }}</td>
                            <td class="num font-medium">{{ Fmt::ms($q->total_ms) }}</td>
                            <td class="num">{{ Fmt::ms($q->avg_ms) }}</td>
                            <td class="num">{{ Fmt::ms($q->p95) }}</td>
                            <td class="num text-faint">{{ Fmt::ms($q->max_ms) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-laracheck::panel>
</x-laracheck::layouts.app>
