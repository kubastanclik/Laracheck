@use('Phpguard\Laracheck\Support\Fmt')
<x-laracheck::layouts.app :period="$period" title="Maile i powiadomienia">
    <div class="card"><div class="card-head"><h2>Wysłane</h2></div><div class="card-body"><x-laracheck::chart :series="$series" label="Liczba wysłanych maili i powiadomień" /></div></div>
    <div class="card">
        @if ($items->isEmpty())
            <div class="empty">Brak maili i powiadomień w tym okresie.</div>
        @else
            <table>
                <thead><tr><th>Typ</th><th>Klasa</th><th>Kanał</th><th class="num">Wysłano</th><th class="num">Błędy</th><th>Ostatnio</th></tr></thead>
                <tbody>
                @foreach ($items as $n)
                    <tr>
                        <td><span class="chip">{{ $n->kind === 'mail' ? 'Mail' : 'Powiadomienie' }}</span></td>
                        <td class="mono">{{ $n->name }}</td>
                        <td>{{ $n->channel ?? '–' }}</td>
                        <td class="num">{{ Fmt::num($n->total) }}</td>
                        <td class="num">@if ($n->failed > 0)<span class="chip critical">{{ Fmt::num($n->failed) }}</span>@else 0 @endif</td>
                        <td class="faint" style="white-space:nowrap">{{ Fmt::ago($n->last_at) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
</x-laracheck::layouts.app>
