@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Support\I18n')
<x-laracheck::layouts.app :period="$period" :title="I18n::t('Mail & notifications')" :crumbs="config('app.name')">
    <x-slot:actions><x-laracheck::search :value="$search" :placeholder="I18n::t('Filter by class or channel…')" /></x-slot:actions>
    <x-laracheck::panel :title="I18n::t('Sent')" body><x-laracheck::chart :series="$series" :label="I18n::t('Number of mails and notifications sent')" /></x-laracheck::panel>
    <x-laracheck::panel :title="I18n::t('By class')">
        @if ($items->isEmpty())
            <x-laracheck::empty :title="$search ? I18n::t('Nothing matches “:term”.', ['term' => $search]) : I18n::t('No mail or notifications in this period')" />
        @else
            <table class="data">
                <thead><tr><th>{{ I18n::t('Type') }}</th><th>{{ I18n::t('Class') }}</th><th>{{ I18n::t('Channel') }}</th><th class="num">{{ I18n::t('Sent') }}</th><th class="num">{{ I18n::t('Failed') }}</th><th>{{ I18n::t('Last') }}</th></tr></thead>
                <tbody>
                @foreach ($items as $n)
                    <tr>
                        <td><span class="chip">{{ $n->kind === 'mail' ? I18n::t('Mail') : I18n::t('Notification') }}</span></td>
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
