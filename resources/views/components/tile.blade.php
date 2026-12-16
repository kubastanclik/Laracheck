@props(['label', 'value', 'bad' => false, 'hint' => null])
<div class="card px-4 py-3.5">
    <div class="flex items-center gap-1.5 text-xs text-faint">
        @if ($bad)<span class="size-1.5 rounded-full bg-critical" aria-hidden="true"></span>@endif
        {{ $label }}
    </div>
    <div class="mt-1.5 truncate text-[22px] leading-tight font-semibold tracking-[-0.02em] tabular-nums {{ $bad ? 'text-critical' : '' }}">{{ $value }}</div>
    @if ($hint)<div class="mt-0.5 text-xs text-faint">{{ $hint }}</div>@endif
</div>
