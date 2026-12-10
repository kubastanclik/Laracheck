@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Http\Controllers\AssetController')
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ isset($title) ? $title.' · ' : '' }}laracheck · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ AssetController::url('laracheck.css') }}">
    <script src="{{ AssetController::url('laracheck.js') }}" defer></script>
</head>
<body>
<div class="shell">
    <aside class="side">
        <a href="{{ route('laracheck.overview') }}" class="brand" style="text-decoration:none"><span class="brand-mark">lc</span>laracheck</a>

        @if (empty($bare))
            @php
                $unresolvedCount = \Phpguard\Laracheck\Models\Issue::where('status', 'unresolved')->count();
                $nav = [
                    ['laracheck.overview', 'Przegląd', null, 'laracheck.overview'],
                    ['laracheck.issues.index', 'Błędy', $unresolvedCount ?: null, 'laracheck.issues.*'],
                    ['laracheck.requests.index', 'Requesty', null, 'laracheck.requests.*,laracheck.traces.*'],
                    ['laracheck.queries.index', 'Zapytania SQL', null, 'laracheck.queries.*'],
                    ['laracheck.outgoing', 'Wychodzące HTTP', null, 'laracheck.outgoing'],
                    ['laracheck.jobs', 'Kolejki i joby', null, 'laracheck.jobs'],
                    ['laracheck.scheduled', 'Harmonogram (cron)', null, 'laracheck.scheduled'],
                    ['laracheck.notifications', 'Maile i powiadomienia', null, 'laracheck.notifications'],
                    ['laracheck.alerts.index', 'Alerty', null, 'laracheck.alerts.*'],
                ];
                $keep = request()->only('period');
            @endphp
            <div>
                <div class="side-label">Aplikacja</div>
                <div class="app-name" title="{{ config('laracheck.environment') }}">{{ config('app.name') }} <span class="faint">· {{ config('laracheck.environment') }}</span></div>
            </div>
            <nav>
                @foreach ($nav as [$name, $label, $count, $active])
                    <a href="{{ route($name, $keep) }}" class="{{ request()->routeIs(...explode(',', $active)) ? 'active' : '' }}">
                        <span>{{ $label }}</span>
                        @if ($count)<span class="count">{{ Fmt::num($count) }}</span>@endif
                    </a>
                @endforeach
            </nav>
        @endif

        <div class="side-foot">
            <a href="{{ url('/') }}">← wróć do aplikacji</a>
            @auth<span class="faint" title="{{ auth()->user()->email ?? '' }}">{{ \Illuminate\Support\Str::limit(auth()->user()->email ?? auth()->user()->name ?? '', 22) }}</span>@endauth
        </div>
    </aside>

    <main class="main">
        <div class="topbar">
            <div>
                @isset($crumbs)<div class="crumbs">{{ $crumbs }}</div>@endisset
                <h1>{{ $heading ?? ($title ?? '') }}</h1>
            </div>
            <div class="row">
                {{ $actions ?? '' }}
                @isset($period)<x-laracheck::period :period="$period" />@endisset
            </div>
        </div>
        <div class="content">
            @if (session('status'))<div class="flash">{{ session('status') }}</div>@endif
            {{ $slot }}
        </div>
    </main>
</div>
</body>
</html>
