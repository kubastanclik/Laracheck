@use('Phpguard\Laracheck\Support\Fmt')
<x-laracheck::layouts.app :period="$period" title="Maile i powiadomienia" :crumbs="config('app.name')">
    <x-laracheck::panel title="Wysłane" body><x-laracheck::chart :series="$series" label="Liczba wysłanych maili i powiadomień" /></x-laracheck::panel>
    <x-laracheck::panel title="Według klasy">
        @if ($items->isEmpty())
            <x-laracheck::empty title="Brak maili i powiadomień w tym okresie" />
        @else
            <table class="data">
                <thead><tr><th>Typ</th><th>Klasa</th><th>Kanał</th><th class="num">Wysłano</th><th class="num">Błędy</th><th>Ostatnio</th></tr></thead>
                <tbody>
                @foreach ($items as $n)
                    <tr>
                        <td><span class="chip">{{ $n->kind === 'mail' ? 'Mail' : 'Powiadomienie' }}</span></td>
                        <td class="mono w-full">{{ $n->name }}</td>
                        <td class="text-faint">{{ $n->channel ?? '–' }}</td>
                        <td class="num font-medium">{{ Fmt::num($n->total) }}</td>
                        <td class="num"><x-laracheck::count :value="$n->failed" /></td>
                        <td class="whitespace-nowrap text-faint">{{ Fmt::ago($n->last_at) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </x-laracheck::panel>
</x-laracheck::layouts.app>
