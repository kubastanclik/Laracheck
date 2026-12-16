@use('Phpguard\Laracheck\Support\Fmt')
<x-laracheck::layouts.app title="Błędy" :crumbs="config('app.name')">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <nav class="segmented" aria-label="Status">
            @foreach (['unresolved' => 'Nierozwiązane', 'resolved' => 'Rozwiązane', 'ignored' => 'Ignorowane'] as $key => $label)
                <a href="{{ route('laracheck.issues.index', ['status' => $key, 'q' => $search ?: null]) }}" class="{{ $status === $key ? 'on' : '' }}">{{ $label }} <span class="ml-1 tabular-nums opacity-60">{{ Fmt::num($counts[$key] ?? 0) }}</span></a>
            @endforeach
        </nav>
        <form method="GET" class="w-full sm:w-80" role="search">
            <input type="hidden" name="status" value="{{ $status }}">
            <input type="search" name="q" value="{{ $search }}" placeholder="Szukaj po klasie lub treści…" aria-label="Szukaj błędów">
        </form>
    </div>

    <x-laracheck::panel>
        @if ($issues->isEmpty())
            <x-laracheck::empty title="Brak błędów o tym statusie" :hint="$search ? 'Nic nie pasuje do „'.$search.'”.' : null" />
        @else
            <table class="data">
                <thead><tr><th>Błąd</th><th class="num">Wystąpienia</th><th>Ostatnio</th><th class="hidden md:table-cell">Pierwszy raz</th><th class="hidden md:table-cell">Środowisko</th></tr></thead>
                <tbody>
                @foreach ($issues as $issue)
                    <tr>
                        <td class="max-w-0 w-full">
                            <div class="flex items-center gap-2">
                                <a href="{{ route('laracheck.issues.show', [$issue]) }}" class="truncate font-medium">{{ $issue->exception_class }}</a>
                                @if ($issue->is_regression && $issue->status === 'unresolved')<span class="chip chip-warning">Regresja</span>@endif
                            </div>
                            <div class="truncate text-muted">{{ $issue->message }}</div>
                            @if ($issue->file)<div class="truncate font-mono text-xs text-faint">{{ $issue->file }}:{{ $issue->line }}</div>@endif
                        </td>
                        <td class="num font-medium">{{ Fmt::num($issue->events_count) }}</td>
                        <td class="whitespace-nowrap text-faint">{{ Fmt::ago($issue->last_seen_at) }}</td>
                        <td class="hidden whitespace-nowrap text-faint md:table-cell">{{ Fmt::ago($issue->first_seen_at) }}</td>
                        <td class="hidden text-faint md:table-cell">{{ $issue->environment ?? '–' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </x-laracheck::panel>
    {{ $issues->links('laracheck::pagination') }}
</x-laracheck::layouts.app>
