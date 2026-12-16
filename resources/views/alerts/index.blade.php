@use('Phpguard\Laracheck\Support\Fmt')
@php $channelLabels = ['email' => 'E-mail', 'slack' => 'Slack', 'discord' => 'Discord', 'webhook' => 'Webhook']; @endphp
<x-laracheck::layouts.app title="Alerty" :crumbs="config('app.name')">
    <x-slot:actions><a href="{{ route('laracheck.alerts.create') }}" class="btn btn-primary">Nowa reguła</a></x-slot:actions>
    <x-laracheck::panel title="Reguły">
        @if ($rules->isEmpty())
            <x-laracheck::empty title="Brak reguł" hint="Dodaj regułę, żeby dostawać powiadomienia o nowych błędach, regresjach albo przekroczonych progach." />
        @else
            <div class="overflow-x-auto">
                <table class="data">
                    <thead><tr><th>Nazwa</th><th>Warunek</th><th>Kanały</th><th>Ostatnio</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($rules as $rule)
                        <tr>
                            <td class="whitespace-nowrap"><span class="font-medium">{{ $rule->name }}</span> @unless ($rule->enabled)<span class="chip ml-1">Wyłączona</span>@endunless</td>
                            <td class="w-full">{{ \Phpguard\Laracheck\Models\AlertRule::LABELS[$rule->type] ?? $rule->type }}
                                @if ($rule->threshold !== null)<div class="text-xs text-faint">próg {{ rtrim(rtrim(number_format($rule->threshold, 2, '.', ''), '0'), '.') }} · okno {{ $rule->window_minutes }} min · przerwa {{ $rule->cooldown_minutes }} min</div>@endif
                            </td>
                            <td><div class="flex flex-wrap gap-1">@foreach (collect($rule->channels)->pluck('type')->unique() as $type)<span class="chip">{{ $channelLabels[$type] ?? $type }}</span>@endforeach</div></td>
                            <td class="whitespace-nowrap text-faint">{{ Fmt::ago($rule->last_triggered_at) }}</td>
                            <td>
                                <div class="flex justify-end gap-1.5">
                                    <form method="POST" action="{{ route('laracheck.alerts.test', [$rule]) }}">@csrf<button class="btn btn-sm" type="submit">Wyślij test</button></form>
                                    <a class="btn btn-sm" href="{{ route('laracheck.alerts.edit', [$rule]) }}">Edytuj</a>
                                    <form method="POST" action="{{ route('laracheck.alerts.destroy', [$rule]) }}" onsubmit="return confirm('Usunąć regułę?')">@csrf @method('DELETE')<button class="btn btn-sm btn-danger" type="submit">Usuń</button></form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-laracheck::panel>
    <x-laracheck::panel title="Historia powiadomień" sub="ostatnie 30">
        @if ($history->isEmpty())
            <x-laracheck::empty title="Jeszcze nic nie wysłano" />
        @else
            <table class="data"><tbody>
            @foreach ($history as $h)
                <tr>
                    <td class="whitespace-nowrap text-faint tabular-nums">{{ Fmt::time($h->created_at) }}</td>
                    <td class="w-full">@if ($h->url)<a href="{{ $h->url }}">{{ $h->subject }}</a>@else{{ $h->subject }}@endif<div class="text-xs text-faint">{{ $h->rule?->name }}</div></td>
                </tr>
            @endforeach
            </tbody></table>
        @endif
    </x-laracheck::panel>
    <p class="text-xs text-faint">Reguły progowe sprawdza co minutę scheduler aplikacji (<span class="mono">php artisan schedule:run</span> w cronie). Nowe błędy i regresje są zgłaszane od razu.</p>
</x-laracheck::layouts.app>
