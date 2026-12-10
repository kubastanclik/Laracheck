@use('Phpguard\Laracheck\Support\Fmt')
<x-laracheck::layouts.app title="Alerty">
    <x-slot:actions><a href="{{ route('laracheck.alerts.create') }}" class="btn primary">Nowa reguła</a></x-slot:actions>
    <div class="card">
        @if ($rules->isEmpty())
            <div class="empty">Brak reguł. Dodaj regułę, żeby dostawać powiadomienia o nowych błędach, regresjach albo przekroczonych progach.</div>
        @else
            <table>
                <thead><tr><th>Nazwa</th><th>Warunek</th><th>Kanały</th><th>Ostatnio wysłany</th><th></th></tr></thead>
                <tbody>
                @foreach ($rules as $rule)
                    <tr>
                        <td><strong>{{ $rule->name }}</strong> @unless ($rule->enabled)<span class="chip">Wyłączona</span>@endunless</td>
                        <td>{{ \Phpguard\Laracheck\Models\AlertRule::LABELS[$rule->type] ?? $rule->type }}
                            @if ($rule->threshold !== null)<div class="faint">próg {{ rtrim(rtrim(number_format($rule->threshold, 2, '.', ''), '0'), '.') }}, okno {{ $rule->window_minutes }} min, przerwa {{ $rule->cooldown_minutes }} min</div>@endif
                        </td>
                        <td class="faint">{{ collect($rule->channels)->map(fn ($c) => $c['type'] === 'email' ? $c['target'] : ucfirst($c['type']))->implode(', ') }}</td>
                        <td class="faint">{{ Fmt::ago($rule->last_triggered_at) }}</td>
                        <td class="row" style="justify-content:flex-end">
                            <form method="POST" action="{{ route('laracheck.alerts.test', [$rule]) }}">@csrf<button class="btn sm" type="submit">Test</button></form>
                            <a class="btn sm" href="{{ route('laracheck.alerts.edit', [$rule]) }}">Edytuj</a>
                            <form method="POST" action="{{ route('laracheck.alerts.destroy', [$rule]) }}" onsubmit="return confirm('Usunąć regułę?')">@csrf @method('DELETE')<button class="btn sm danger" type="submit">Usuń</button></form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
    <div class="card">
        <div class="card-head"><h2>Historia powiadomień</h2></div>
        @if ($history->isEmpty())
            <div class="empty">Jeszcze nic nie wysłano.</div>
        @else
            <table><tbody>
            @foreach ($history as $h)
                <tr>
                    <td class="faint" style="white-space:nowrap">{{ Fmt::time($h->created_at) }}</td>
                    <td>@if ($h->url)<a href="{{ $h->url }}">{{ $h->subject }}</a>@else{{ $h->subject }}@endif<div class="faint">{{ $h->rule?->name }}</div></td>
                </tr>
            @endforeach
            </tbody></table>
        @endif
    </div>
</x-laracheck::layouts.app>
