@use('Phpguard\Laracheck\Support\I18n')
@if ($paginator->hasPages())
    <nav class="flex items-center justify-between" aria-label="{{ I18n::t('Pagination') }}">
        <span class="text-xs text-faint">{{ I18n::t('Page :page of :pages', ['page' => $paginator->currentPage(), 'pages' => $paginator->lastPage()]) }}</span>
        <div class="flex gap-2">
            @if ($paginator->onFirstPage())<span class="btn btn-sm" aria-disabled="true">← {{ I18n::t('Previous') }}</span>@else<a class="btn btn-sm" href="{{ $paginator->previousPageUrl() }}">← {{ I18n::t('Previous') }}</a>@endif
            @if ($paginator->hasMorePages())<a class="btn btn-sm" href="{{ $paginator->nextPageUrl() }}">{{ I18n::t('Next') }} →</a>@else<span class="btn btn-sm" aria-disabled="true">{{ I18n::t('Next') }} →</span>@endif
        </div>
    </nav>
@endif
