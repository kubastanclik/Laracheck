@if ($paginator->hasPages())
    <nav class="flex items-center justify-between" aria-label="Stronicowanie">
        <span class="text-xs text-faint">Strona {{ $paginator->currentPage() }} z {{ $paginator->lastPage() }}</span>
        <div class="flex gap-2">
            @if ($paginator->onFirstPage())<span class="btn btn-sm" aria-disabled="true">← Poprzednia</span>@else<a class="btn btn-sm" href="{{ $paginator->previousPageUrl() }}">← Poprzednia</a>@endif
            @if ($paginator->hasMorePages())<a class="btn btn-sm" href="{{ $paginator->nextPageUrl() }}">Następna →</a>@else<span class="btn btn-sm" aria-disabled="true">Następna →</span>@endif
        </div>
    </nav>
@endif
