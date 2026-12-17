@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Support\I18n')
@use('Phpguard\Laracheck\Models\AlertRule')
@php $channelLabels = ['email' => 'E-mail', 'slack' => 'Slack', 'discord' => 'Discord', 'webhook' => 'Webhook']; @endphp
<x-laracheck::layouts.app :title="I18n::t('Alerts')" :crumbs="config('app.name')">
    <x-slot:actions>
        <x-laracheck::search :value="$search" :placeholder="I18n::t('Filter rules…')" />
        <a href="{{ route('laracheck.alerts.create') }}" class="btn btn-primary">{{ I18n::t('New rule') }}</a>
    </x-slot:actions>
    <x-laracheck::panel :title="I18n::t('Rules')">
        @if ($rules->isEmpty())
            <x-laracheck::empty :title="$search ? I18n::t('Nothing matches “:term”.', ['term' => $search]) : I18n::t('No rules yet')" :hint="$search ? null : I18n::t('Add a rule to get notified about new issues, regressions or crossed thresholds.')" />
        @else
            <div class="overflow-x-auto">
                <table class="data">
                    <thead><tr><th>{{ I18n::t('Name') }}</th><th>{{ I18n::t('Condition') }}</th><th>{{ I18n::t('Channels') }}</th><th>{{ I18n::t('Last fired') }}</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($rules as $rule)
                        <tr>
                            <td class="whitespace-nowrap"><span class="font-medium">{{ $rule->name }}</span> @unless ($rule->enabled)<span class="chip ml-1">{{ I18n::t('Disabled') }}</span>@endunless</td>
                            <td class="w-full">{{ AlertRule::label($rule->type) }}
                                @if ($rule->threshold !== null)<div class="text-xs text-faint">{{ I18n::t('threshold :threshold · window :window min · pause :cooldown min', ['threshold' => rtrim(rtrim(number_format($rule->threshold, 2, '.', ''), '0'), '.'), 'window' => $rule->window_minutes, 'cooldown' => $rule->cooldown_minutes]) }}</div>@endif
                                @if ($rule->filterSummary())<div class="mt-1 flex flex-wrap gap-1">@foreach ($rule->filterSummary() as $part)<span class="chip">{{ $part }}</span>@endforeach</div>@endif
                            </td>
                            <td><div class="flex flex-wrap gap-1">@foreach (collect($rule->channels)->pluck('type')->unique() as $type)<span class="chip">{{ $channelLabels[$type] ?? $type }}</span>@endforeach</div></td>
                            <td class="whitespace-nowrap text-faint">{{ Fmt::ago($rule->last_triggered_at) }}</td>
                            <td>
                                <div class="flex justify-end gap-1.5">
                                    <form method="POST" action="{{ route('laracheck.alerts.test', [$rule]) }}">@csrf<button class="btn btn-sm" type="submit">{{ I18n::t('Send test') }}</button></form>
                                    <a class="btn btn-sm" href="{{ route('laracheck.alerts.edit', [$rule]) }}">{{ I18n::t('Edit') }}</a>
                                    <form method="POST" action="{{ route('laracheck.alerts.destroy', [$rule]) }}" onsubmit="return confirm(this.dataset.confirm)" data-confirm="{{ I18n::t('Delete this rule?') }}">@csrf @method('DELETE')<button class="btn btn-sm btn-danger" type="submit">{{ I18n::t('Delete') }}</button></form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-laracheck::panel>
    <x-laracheck::panel :title="I18n::t('Notification history')" :sub="I18n::t('last 30')">
        @if ($history->isEmpty())
            <x-laracheck::empty :title="I18n::t('Nothing sent yet')" />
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
    <p class="text-xs text-faint">{{ I18n::t('Threshold rules are checked every minute by your app\'s scheduler (php artisan schedule:run in cron). New issues and regressions are reported right away.') }}</p>
</x-laracheck::layouts.app>
