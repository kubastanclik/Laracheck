@if ($paginator->hasPages())
    <div class="row">
        @if ($paginator->onFirstPage())<span class="btn sm" aria-disabled="true">← Poprzednia</span>@else<a class="btn sm" href="{{ $paginator->previousPageUrl() }}">← Poprzednia</a>@endif
        <span class="faint">Strona {{ $paginator->currentPage() }} z {{ $paginator->lastPage() }}</span>
        @if ($paginator->hasMorePages())<a class="btn sm" href="{{ $paginator->nextPageUrl() }}">Następna →</a>@else<span class="btn sm" aria-disabled="true">Następna →</span>@endif
    </div>
@endif
