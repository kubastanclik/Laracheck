@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Support\I18n')
@php
    $titles = ['n-plus-one' => I18n::t('N+1 suspects'), 'slow' => I18n::t('Slow queries'), 'all' => I18n::t('All queries')];
    $sortLink = fn ($key, $label) => '<a href="'.e(Fmt::url(['sort' => $key, 'page' => null])).'"'.($sort === $key ? ' class="!text-ink"' : '').'>'.e($label).($sort === $key ? ' ↓' : '').'</a>';
@endphp
<x-laracheck::layouts.app :period="$period" :title="$titles[$kind]" :crumbs="I18n::t('SQL queries')">
    <x-slot:actions><x-laracheck::search :value="$search" :placeholder="I18n::t('Filter by SQL…')" /></x-slot:actions>

    <nav class="segmented" aria-label="{{ I18n::t('SQL queries') }}">
        @foreach ($titles as $key => $label)
            <a href="{{ route('laracheck.queries.list', ['kind' => $key, 'period' => $period->key, 'q' => $search ?: null]) }}" class="{{ $kind === $key ? 'on' : '' }}">{{ $label }}</a>
        @endforeach
    </nav>

    <x-laracheck::panel>
        @if ($rows->isEmpty())
            <x-laracheck::empty :title="$search ? I18n::t('Nothing matches “:term”.', ['term' => $search]) : I18n::t('No queries in this period')" />
        @else
            @include('laracheck::queries._table', ['kind' => $kind, 'rows' => $rows, 'sortLink' => $sortLink])
        @endif
    </x-laracheck::panel>
    {{ $rows->links('laracheck::pagination') }}
</x-laracheck::layouts.app>
