@props(['title', 'hint' => null])
<div class="px-6 py-12 text-center">
    <div class="mx-auto mb-3 grid size-9 place-items-center rounded-full bg-sunken text-faint">
        <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
    </div>
    <div class="text-[13.5px] font-medium">{{ $title }}</div>
    @if ($hint)<div class="mx-auto mt-1 max-w-md text-[13px] text-faint">{{ $hint }}</div>@endif
</div>
