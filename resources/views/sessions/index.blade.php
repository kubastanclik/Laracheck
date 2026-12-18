@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Support\I18n')
<x-laracheck::layouts.app :period="$period" :title="I18n::t('Sessions')" :crumbs="config('app.name')">
    <x-slot:actions><x-laracheck::search :value="$search" :placeholder="I18n::t('Filter by URL, user, IP or ID…')" /></x-slot:actions>

    <x-laracheck::ingest-warning />

    <nav class="segmented" aria-label="{{ I18n::t('Filter') }}">
        @foreach (['all' => I18n::t('All'), 'errors' => I18n::t('With errors'), 'replay' => I18n::t('With replay')] as $key => $label)
            <a href="{{ Fmt::url(['filter' => $key === 'all' ? null : $key, 'page' => null]) }}" class="{{ $filter === $key ? 'on' : '' }}">{{ $label }}</a>
        @endforeach
    </nav>

    <x-laracheck::panel>
        @if ($sessions->isEmpty())
            <x-laracheck::empty :title="$search ? I18n::t('Nothing matches “:term”.', ['term' => $search]) : I18n::t('No browser sessions in this period')"
                :hint="$search ? null : I18n::t('The browser SDK is added to your HTML pages automatically; sessions appear after the first visits.')" />
        @else
            <div class="overflow-x-auto">
                <table class="data">
                    <thead><tr><th>{{ I18n::t('Entry page') }}</th><th>{{ I18n::t('User') }}</th><th class="num">{{ I18n::t('Pages') }}</th><th class="num">{{ I18n::t('Errors') }}</th><th class="num">{{ I18n::t('Duration') }}</th><th class="hidden md:table-cell">{{ I18n::t('Browser') }}</th><th>{{ I18n::t('Last activity') }}</th></tr></thead>
                    <tbody>
                    @foreach ($sessions as $s)
                        @php $duration = \Carbon\Carbon::parse($s->started_at)->diffInMilliseconds(\Carbon\Carbon::parse($s->last_seen_at)); @endphp
                        <tr>
                            <td class="max-w-0 w-full">
                                <a href="{{ route('laracheck.sessions.show', $s->id) }}" class="flex min-w-0 items-center gap-2 no-underline">
                                    @if ($s->has_replay)<span class="chip chip-info shrink-0" title="{{ I18n::t('Replay available') }}"><svg viewBox="0 0 24 24" class="size-3" fill="currentColor" aria-hidden="true"><path d="M8 5.5v13l11-6.5z"/></svg>{{ I18n::t('Replay') }}</span>@endif
                                    <span class="mono truncate">{{ $s->entry_url }}</span>
                                </a>
                            </td>
                            <td class="whitespace-nowrap">{{ $s->user_id ?? '–' }}</td>
                            <td class="num">{{ Fmt::num($s->page_views) }}</td>
                            <td class="num"><x-laracheck::count :value="$s->errors_count" /></td>
                            <td class="num">{{ Fmt::clock($duration) }}</td>
                            <td class="hidden whitespace-nowrap text-faint md:table-cell">{{ Fmt::browser($s->user_agent) }}</td>
                            <td class="whitespace-nowrap text-faint">{{ Fmt::ago($s->last_seen_at) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-laracheck::panel>
    {{ $sessions->links('laracheck::pagination') }}
</x-laracheck::layouts.app>
