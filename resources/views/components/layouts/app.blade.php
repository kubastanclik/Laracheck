@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Support\I18n')
@use('Phpguard\Laracheck\Support\Navigation')
@use('Phpguard\Laracheck\Support\Preferences')
@use('Phpguard\Laracheck\Http\Controllers\AssetController')
@php $preferences = Preferences::current(); @endphp
<!DOCTYPE html>
<html lang="{{ I18n::locale() }}" data-theme="{{ $preferences->theme }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ isset($title) ? $title.' · ' : '' }}laracheck · {{ config('app.name') }}</title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='8' fill='%2317171c'/%3E%3Cpath d='M9 17l4.5 4.5L23 11' stroke='%23fff' stroke-width='3' fill='none' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E">
    <link rel="preload" href="{{ route('laracheck.asset', 'geist-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ AssetController::url('laracheck.css') }}">
    <script src="{{ AssetController::url('laracheck.js') }}" defer></script>
    {{ $head ?? '' }}
</head>
<body>
<a href="#content" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 btn">{{ I18n::t('Skip to content') }}</a>
<div class="min-h-dvh lg:grid lg:grid-cols-[236px_1fr]">
    <aside class="flex flex-col gap-5 border-b border-line bg-canvas px-4 py-5 lg:sticky lg:top-0 lg:h-dvh lg:overflow-y-auto lg:border-r lg:border-b-0">
        <a href="{{ route('laracheck.overview') }}" class="flex items-center gap-2.5 px-2 no-underline hover:text-ink">
            <span class="grid size-7 place-items-center rounded-lg bg-ink text-surface shadow-sm">
                <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
            </span>
            <span class="text-[15px] font-semibold tracking-tight">laracheck</span>
        </a>

        @if (empty($bare))
            @php
                $counts = ['laracheck.issues.index' => \Phpguard\Laracheck\Models\Issue::where('status', 'unresolved')->count()];
                $keep = request()->only('period');
            @endphp
            <div class="rounded-lg border border-line bg-surface px-3 py-2.5">
                <div class="truncate text-[13px] font-medium">{{ config('app.name') }}</div>
                <div class="mt-0.5 flex items-center gap-1.5 text-xs text-faint">
                    <span class="size-1.5 rounded-full {{ config('laracheck.enabled') ? 'bg-good' : 'bg-faint' }}"></span>
                    {{ config('laracheck.environment') }} · {{ config('laracheck.enabled') ? I18n::t('collecting') : I18n::t('disabled') }}
                </div>
            </div>

            <button type="button" data-palette-open class="flex h-8 w-full cursor-pointer items-center gap-2 rounded-lg border border-line bg-surface px-2.5 text-[13px] text-faint shadow-[0_1px_0_rgb(0_0_0/0.03)] transition hover:border-faint/50 hover:text-muted">
                <svg viewBox="0 0 24 24" class="size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                <span class="grow text-left">{{ I18n::t('Search…') }}</span>
                <kbd class="kbd" data-shortcut>Ctrl K</kbd>
            </button>

            <nav class="-mx-1 flex gap-0.5 overflow-x-auto lg:flex-col" aria-label="{{ I18n::t('Sections') }}">
                @foreach (Navigation::items() as $item)
                    @php
                        $isActive = request()->routeIs(...explode(',', $item['active']));
                        $count = $counts[$item['route']] ?? null;
                    @endphp
                    <a href="{{ route($item['route'], $item['route'] === 'laracheck.settings' ? [] : $keep) }}" @if ($isActive) aria-current="page" @endif
                       class="group flex shrink-0 items-center gap-2.5 rounded-lg px-2.5 py-1.5 text-[13.5px] no-underline transition {{ $isActive ? 'bg-surface font-medium text-ink shadow-sm ring-1 ring-line' : 'text-muted hover:bg-sunken hover:text-ink' }} {{ $item['route'] === 'laracheck.settings' ? 'lg:mt-3' : '' }}">
                        <svg viewBox="0 0 24 24" class="size-4 shrink-0 {{ $isActive ? 'text-ink' : 'text-faint group-hover:text-muted' }}" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $item['icon'] }}"/></svg>
                        <span class="grow">{{ Navigation::label($item) }}</span>
                        @if ($count)<span class="rounded-md bg-critical/10 px-1.5 text-[11px] font-semibold text-critical tabular-nums">{{ Fmt::num($count) }}</span>@endif
                    </a>
                @endforeach
            </nav>
        @endif

        <div class="mt-auto hidden space-y-1 px-2 text-xs text-faint lg:block">
            <a href="{{ url('/') }}" class="text-faint no-underline hover:text-ink">← {{ I18n::t('Back to the app') }}</a>
            @auth<div class="truncate" title="{{ auth()->user()->email ?? '' }}">{{ auth()->user()->email ?? auth()->user()->name ?? '' }}</div>@endauth
        </div>
    </aside>

    <main id="content" class="min-w-0">
        <div class="mx-auto max-w-[1400px] px-5 py-6 lg:px-8 lg:py-7">
            <header class="mb-6 flex flex-wrap items-end justify-between gap-4">
                <div class="min-w-0">
                    @isset($crumbs)<div class="mb-1 truncate text-xs text-faint">{{ $crumbs }}</div>@endisset
                    <h1 class="truncate text-[22px] font-semibold tracking-[-0.02em]">{{ $heading ?? ($title ?? '') }}</h1>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    {{ $actions ?? '' }}
                    @isset($period)<x-laracheck::period :period="$period" />@endisset
                </div>
            </header>

            @if (session('status'))
                <div class="mb-5 flex items-center gap-2 rounded-lg border border-good/25 bg-good/8 px-4 py-2.5 text-[13px] text-good" role="status">
                    <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
                    {{ session('status') }}
                </div>
            @endif

            <div class="space-y-5">{{ $slot }}</div>
        </div>
    </main>
</div>

@if (empty($bare))
    {{-- Command palette: Ctrl/Cmd + K (see laracheck.js) --}}
    <dialog id="palette" class="palette" aria-label="{{ I18n::t('Search') }}"
            data-endpoint="{{ route('laracheck.search') }}" data-empty="{{ I18n::t('Nothing found') }}" data-error="{{ I18n::t('Search failed') }}">
        <div class="palette-box">
            <div class="palette-input">
                <svg viewBox="0 0 24 24" class="size-[18px] shrink-0 text-faint" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                <input type="text" placeholder="{{ I18n::t('Search issues, sessions, routes, queries, jobs…') }}" autocomplete="off" spellcheck="false"
                       role="combobox" aria-expanded="true" aria-controls="palette-results" aria-autocomplete="list">
                <kbd class="kbd">Esc</kbd>
            </div>
            <ul id="palette-results" class="palette-results" role="listbox"></ul>
            <div class="palette-foot">
                <span><kbd class="kbd">↑</kbd><kbd class="kbd">↓</kbd> {{ I18n::t('navigate') }}</span>
                <span><kbd class="kbd">↵</kbd> {{ I18n::t('open') }}</span>
                <span class="ml-auto">{{ I18n::t('Tip: paste a trace or session ID') }}</span>
            </div>
        </div>
    </dialog>
@endif
</body>
</html>
