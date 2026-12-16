@props(['title' => null, 'sub' => null, 'body' => false])
{{-- Tables get clipped to the rounded corners; body panels stay unclipped so chart tooltips can overflow. --}}
<section {{ $attributes->merge(['class' => 'card'.($body ? '' : ' overflow-hidden')]) }}>
    @if ($title || isset($aside))
        <div class="card-head">
            <h2>{{ $title }}@if ($sub) <span class="sub">· {{ $sub }}</span>@endif</h2>
            @isset($aside)<div class="flex items-center gap-2 text-xs">{{ $aside }}</div>@endisset
        </div>
    @endif
    @if ($body)<div class="card-body">{{ $slot }}</div>@else{{ $slot }}@endif
</section>
