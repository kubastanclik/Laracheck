@props(['period'])
@use('Phpguard\Laracheck\Support\Fmt')
<nav class="segmented" aria-label="Zakres czasu">
    @foreach (\Phpguard\Laracheck\Support\Period::OPTIONS as $key => $option)
        <a href="{{ Fmt::url(['period' => $key, 'page' => null]) }}" class="{{ $period->key === $key ? 'on' : '' }}" @if ($period->key === $key) aria-current="true" @endif>{{ $option['label'] }}</a>
    @endforeach
</nav>
