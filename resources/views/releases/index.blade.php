@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Support\I18n')
<x-laracheck::layouts.app :title="I18n::t('Releases')" :crumbs="config('app.name')">
    <x-slot:actions><x-laracheck::search :value="$search" :placeholder="I18n::t('Filter releases…')" /></x-slot:actions>
    <x-laracheck::panel :title="I18n::t('Deploys')">
        @if ($deploys->isEmpty())
            <x-laracheck::empty :title="$search ? I18n::t('Nothing matches “:term”.', ['term' => $search]) : I18n::t('No deploys yet')"
                :hint="$search ? null : I18n::t('Run php artisan laracheck:deploy after each deploy, or set LARACHECK_RELEASE (for example to the git commit): a new value is recorded as a deploy automatically.')" />
        @else
            <div class="overflow-x-auto">
                <table class="data">
                    <thead><tr><th>{{ I18n::t('Release') }}</th><th>{{ I18n::t('Environment') }}</th><th>{{ I18n::t('Deployed') }}</th><th class="num">{{ I18n::t('New issues') }}</th><th class="num">{{ I18n::t('Errors') }}</th></tr></thead>
                    <tbody>
                    @foreach ($deploys as $d)
                        <tr>
                            <td class="w-full"><a href="{{ route('laracheck.releases.show', $d->id) }}" class="mono font-medium">{{ $d->release }}</a>@if ($d->notes)<div class="mt-0.5 truncate text-xs text-faint">{{ $d->notes }}</div>@endif</td>
                            <td class="text-faint">{{ $d->environment ?? '–' }}</td>
                            <td class="whitespace-nowrap text-faint" title="{{ Fmt::time($d->deployed_at) }}">{{ Fmt::ago($d->deployed_at) }}</td>
                            <td class="num">@if ($newIssues[$d->release] ?? 0)<a href="{{ route('laracheck.issues.index', ['release' => $d->release]) }}" class="no-underline"><x-laracheck::count :value="$newIssues[$d->release]" /></a>@else<x-laracheck::count :value="0" />@endif</td>
                            <td class="num">{{ Fmt::num($events[$d->release] ?? 0) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-laracheck::panel>
    {{ $deploys->links('laracheck::pagination') }}
</x-laracheck::layouts.app>
