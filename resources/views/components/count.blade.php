@props(['value', 'tone' => 'critical'])
@use('Phpguard\Laracheck\Support\Fmt')
@if ($value > 0)<span class="chip chip-{{ $tone }} tabular-nums">{{ Fmt::num($value) }}</span>@else<span class="text-faint">0</span>@endif
