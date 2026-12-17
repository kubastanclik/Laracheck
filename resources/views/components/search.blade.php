@props(['value' => '', 'placeholder' => null, 'keep' => ['period', 'sort', 'status', 'platform', 'filter', 'method', 'route', 'assignee', 'release', 'level']])
@use('Phpguard\Laracheck\Support\I18n')
{{-- GET search box: keeps the page's other filters, drops the page number. --}}
<form method="GET" role="search" {{ $attributes->merge(['class' => 'relative w-full sm:w-64']) }}>
    @foreach ($keep as $name)
        @if (is_string(request()->query($name)) && request()->query($name) !== '')<input type="hidden" name="{{ $name }}" value="{{ request()->query($name) }}">@endif
    @endforeach
    <svg viewBox="0 0 24 24" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-faint" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
    <input type="search" name="q" value="{{ $value }}" placeholder="{{ $placeholder ?? I18n::t('Search…') }}" aria-label="{{ $placeholder ?? I18n::t('Search') }}" class="!h-8 !pl-9">
</form>
