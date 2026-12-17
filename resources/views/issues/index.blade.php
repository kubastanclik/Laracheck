@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Support\I18n')
<x-laracheck::layouts.app :title="I18n::t('Issues')" :crumbs="config('app.name')">
    <x-slot:actions><x-laracheck::search :value="$search" :placeholder="I18n::t('Search by class, message or file…')" /></x-slot:actions>

    <div class="flex flex-wrap items-center justify-between gap-3">
        <nav class="segmented" aria-label="{{ I18n::t('Status') }}">
            @foreach (['unresolved' => I18n::t('Unresolved'), 'resolved' => I18n::t('Resolved'), 'ignored' => I18n::t('Ignored')] as $key => $label)
                <a href="{{ Fmt::url(['status' => $key, 'page' => null]) }}" class="{{ $status === $key ? 'on' : '' }}">{{ $label }} <span class="ml-1 tabular-nums opacity-60">{{ Fmt::num($counts[$key] ?? 0) }}</span></a>
            @endforeach
        </nav>
        <div class="flex flex-wrap gap-3">
        <nav class="segmented" aria-label="{{ I18n::t('Assignee') }}">
            @foreach (array_filter(['' => I18n::t('Anyone'), 'me' => $me ? I18n::t('Mine') : null, 'none' => I18n::t('Unassigned')]) as $key => $label)
                <a href="{{ Fmt::url(['assignee' => $key ?: null, 'page' => null]) }}" class="{{ $assignee === (string) $key ? 'on' : '' }}">{{ $label }}</a>
            @endforeach
        </nav>
        <nav class="segmented" aria-label="{{ I18n::t('Platform') }}">
            @foreach ([null => I18n::t('All'), 'php' => I18n::t('Backend'), 'javascript' => I18n::t('Frontend')] as $key => $label)
                <a href="{{ Fmt::url(['platform' => $key ?: null, 'page' => null]) }}" class="{{ $platform === ($key ?: null) ? 'on' : '' }}">{{ $label }}</a>
            @endforeach
        </nav>
        </div>
    </div>

    <x-laracheck::panel>
        @if ($issues->isEmpty())
            <x-laracheck::empty :title="I18n::t('No issues with this status')" :hint="$search ? I18n::t('Nothing matches “:term”.', ['term' => $search]) : null" />
        @else
            <table class="data">
                <thead><tr><th>{{ I18n::t('Issue') }}</th><th class="num">{{ I18n::t('Events') }}</th><th>{{ I18n::t('Last seen') }}</th><th class="hidden md:table-cell">{{ I18n::t('First seen') }}</th><th class="hidden md:table-cell">{{ I18n::t('Environment') }}</th></tr></thead>
                <tbody>
                @foreach ($issues as $issue)
                    <tr>
                        <td class="max-w-0 w-full">
                            <div class="flex items-center gap-2">
                                <x-laracheck::platform :platform="$issue->platform" />
                                <a href="{{ route('laracheck.issues.show', [$issue]) }}" class="truncate font-medium">{{ $issue->exception_class }}</a>
                                @if ($issue->is_regression && $issue->status === 'unresolved')<span class="chip chip-warning">{{ I18n::t('Regression') }}</span>@endif
                                @if ($issue->assignee)<span class="chip" title="{{ I18n::t('Assignee') }}">{{ $issue->assignee }}</span>@endif
                            </div>
                            <div class="mt-0.5 truncate text-muted">{{ $issue->message }}</div>
                            @if ($issue->file)<div class="truncate font-mono text-xs text-faint">{{ $issue->file }}:{{ $issue->line }}</div>@endif
                        </td>
                        <td class="num font-medium">{{ Fmt::num($issue->events_count) }}</td>
                        <td class="whitespace-nowrap text-faint">{{ Fmt::ago($issue->last_seen_at) }}</td>
                        <td class="hidden whitespace-nowrap text-faint md:table-cell">{{ Fmt::ago($issue->first_seen_at) }}</td>
                        <td class="hidden text-faint md:table-cell">{{ $issue->environment ?? '–' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </x-laracheck::panel>
    {{ $issues->links('laracheck::pagination') }}
</x-laracheck::layouts.app>
