@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Http\Controllers\AssetController')
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ isset($title) ? $title.' · ' : '' }}laracheck · {{ config('app.name') }}</title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='8' fill='%2317171c'/%3E%3Cpath d='M9 17l4.5 4.5L23 11' stroke='%23fff' stroke-width='3' fill='none' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E">
    <link rel="preload" href="{{ route('laracheck.asset', 'geist-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ AssetController::url('laracheck.css') }}">
    <script src="{{ AssetController::url('laracheck.js') }}" defer></script>
</head>
<body>
<a href="#content" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 btn">Przejdź do treści</a>
<div class="min-h-dvh lg:grid lg:grid-cols-[236px_1fr]">
    <aside class="flex flex-col gap-6 border-b border-line bg-canvas px-4 py-5 lg:sticky lg:top-0 lg:h-dvh lg:overflow-y-auto lg:border-r lg:border-b-0">
        <a href="{{ route('laracheck.overview') }}" class="flex items-center gap-2.5 px-2 no-underline hover:text-ink">
            <span class="grid size-7 place-items-center rounded-lg bg-ink text-surface shadow-sm">
                <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
            </span>
            <span class="text-[15px] font-semibold tracking-tight">laracheck</span>
        </a>

        @if (empty($bare))
            @php
                $unresolvedCount = \Phpguard\Laracheck\Models\Issue::where('status', 'unresolved')->count();
                $nav = [
                    ['laracheck.overview', 'Przegląd', null, 'laracheck.overview', 'M3 12h4l3 8 4-16 3 8h4'],
                    ['laracheck.issues.index', 'Błędy', $unresolvedCount ?: null, 'laracheck.issues.*', 'M12 9v4m0 4h.01M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z'],
                    ['laracheck.requests.index', 'Requesty', null, 'laracheck.requests.*,laracheck.traces.*', 'M4 6h16M4 12h16M4 18h10'],
                    ['laracheck.queries.index', 'Zapytania SQL', null, 'laracheck.queries.*', 'M4 6c0-1.7 3.6-3 8-3s8 1.3 8 3-3.6 3-8 3-8-1.3-8-3zm0 0v12c0 1.7 3.6 3 8 3s8-1.3 8-3V6M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3'],
                    ['laracheck.outgoing', 'Wychodzące HTTP', null, 'laracheck.outgoing', 'M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 01-1 1H5a1 1 0 01-1-1V7a1 1 0 011-1h5'],
                    ['laracheck.jobs', 'Kolejki i joby', null, 'laracheck.jobs', 'M4 7h16M4 12h16M4 17h16M8 7v10'],
                    ['laracheck.scheduled', 'Harmonogram', null, 'laracheck.scheduled', 'M12 7v5l3 2m6-2a9 9 0 11-18 0 9 9 0 0118 0z'],
                    ['laracheck.notifications', 'Maile i powiadomienia', null, 'laracheck.notifications', 'M4 6h16v12H4zM4 7l8 6 8-6'],
                    ['laracheck.alerts.index', 'Alerty', null, 'laracheck.alerts.*', 'M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2a2 2 0 01-.6 1.4L4 17h5m6 0a3 3 0 01-6 0'],
                ];
                $keep = request()->only('period');
            @endphp
            <div class="rounded-lg border border-line bg-surface px-3 py-2.5">
                <div class="truncate text-[13px] font-medium">{{ config('app.name') }}</div>
                <div class="mt-0.5 flex items-center gap-1.5 text-xs text-faint">
                    <span class="size-1.5 rounded-full {{ config('laracheck.enabled') ? 'bg-good' : 'bg-faint' }}"></span>
                    {{ config('laracheck.environment') }} · {{ config('laracheck.enabled') ? 'zbiera dane' : 'wyłączony' }}
                </div>
            </div>
            <nav class="-mx-1 flex gap-0.5 overflow-x-auto lg:flex-col" aria-label="Sekcje">
                @foreach ($nav as [$name, $label, $count, $active, $icon])
                    @php $isActive = request()->routeIs(...explode(',', $active)); @endphp
                    <a href="{{ route($name, $keep) }}" @if ($isActive) aria-current="page" @endif
                       class="group flex shrink-0 items-center gap-2.5 rounded-lg px-2.5 py-1.5 text-[13.5px] no-underline transition {{ $isActive ? 'bg-surface font-medium text-ink shadow-sm ring-1 ring-line' : 'text-muted hover:bg-sunken hover:text-ink' }}">
                        <svg viewBox="0 0 24 24" class="size-4 shrink-0 {{ $isActive ? 'text-ink' : 'text-faint group-hover:text-muted' }}" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icon }}"/></svg>
                        <span class="grow">{{ $label }}</span>
                        @if ($count)<span class="rounded-md bg-critical/10 px-1.5 text-[11px] font-semibold text-critical tabular-nums">{{ Fmt::num($count) }}</span>@endif
                    </a>
                @endforeach
            </nav>
        @endif

        <div class="mt-auto hidden space-y-1 px-2 text-xs text-faint lg:block">
            <a href="{{ url('/') }}" class="text-faint no-underline hover:text-ink">← Wróć do aplikacji</a>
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
</body>
</html>
