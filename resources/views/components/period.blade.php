@props(['period'])
@use('Phpguard\Laracheck\Support\Fmt')
<div class="segmented" role="group" aria-label="Zakres czasu">
    @foreach (\Phpguard\Laracheck\Support\Period::OPTIONS as $key => $option)
        <a href="{{ Fmt::url(['period' => $key, 'page' => null]) }}" class="{{ $period->key === $key ? 'on' : '' }}">{{ $option['label'] }}</a>
    @endforeach
</div>
