@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Support\I18n')
@php
    $meta = [
        'n-plus-one' => [I18n::t('N+1 suspects'), I18n::t('the same query ≥ :count× in one request or job', ['count' => config('laracheck.n_plus_one_threshold')]),
            I18n::t('No N+1 problems found'), I18n::t('No query repeated suspiciously often within a single request.')],
        'slow' => [I18n::t('Slow queries'), I18n::t('single runs ≥ :ms', ['ms' => Fmt::ms(config('laracheck.slow_query_ms', 100))]),
            I18n::t('No slow queries'), I18n::t('Every query finished under :ms.', ['ms' => Fmt::ms(config('laracheck.slow_query_ms', 100))])],
        'all' => [I18n::t('All queries'), I18n::t('grouped by statement, without parameter values'), I18n::t('No queries in this period'), null],
    ];
@endphp
<x-laracheck::layouts.app :period="$period" :title="I18n::t('SQL queries')" :crumbs="config('app.name')">
    <x-slot:actions><x-laracheck::search :value="$search" :placeholder="I18n::t('Filter by SQL…')" /></x-slot:actions>

    @foreach ($sections as $kind => $section)
        @php [$title, $sub, $emptyTitle, $emptyHint] = $meta[$kind]; @endphp
        <x-laracheck::panel :title="$title" :sub="$sub">
            <x-slot:aside>
                @if ($section['total'] > 0)
                    <a href="{{ route('laracheck.queries.list', ['kind' => $kind, 'period' => $period->key, 'q' => $search ?: null]) }}" class="text-faint no-underline hover:text-ink">
                        {{ $section['total'] > $preview ? I18n::t('View all :count', ['count' => Fmt::num($section['total'])]) : I18n::t('Open list') }} →
                    </a>
                @endif
            </x-slot:aside>
            @if ($section['rows']->isEmpty())
                <x-laracheck::empty :title="$search ? I18n::t('Nothing matches “:term”.', ['term' => $search]) : $emptyTitle" :hint="$search ? null : $emptyHint" />
            @else
                @include('laracheck::queries._table', ['kind' => $kind, 'rows' => $section['rows']])
            @endif
        </x-laracheck::panel>
    @endforeach
</x-laracheck::layouts.app>
