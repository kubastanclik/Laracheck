@props(['period'])
@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Support\I18n')
<nav class="segmented" aria-label="{{ I18n::t('Time range') }}">
    @foreach (\Phpguard\Laracheck\Support\Period::OPTIONS as $key => $option)
        <a href="{{ Fmt::url(['period' => $key, 'page' => null]) }}" class="{{ $period->key === $key ? 'on' : '' }}" @if ($period->key === $key) aria-current="true" @endif>{{ $option['label'] }}</a>
    @endforeach
</nav>
