@use('Phpguard\Laracheck\Support\Fmt')
<x-laracheck::layouts.app title="Błędy">
    <div class="row">
        <div class="segmented">
            @foreach (['unresolved' => 'Nierozwiązane', 'resolved' => 'Rozwiązane', 'ignored' => 'Ignorowane'] as $key => $label)
                <a href="{{ route('laracheck.issues.index', ['status' => $key, 'q' => $search ?: null]) }}" class="{{ $status === $key ? 'on' : '' }}">{{ $label }} <span class="faint">{{ Fmt::num($counts[$key] ?? 0) }}</span></a>
            @endforeach
        </div>
        <form method="GET" class="grow" style="max-width:360px">
            <input type="hidden" name="status" value="{{ $status }}">
            <input type="search" name="q" value="{{ $search }}" placeholder="Szukaj po klasie lub treści…">
        </form>
    </div>

    <div class="card">
        @if ($issues->isEmpty())
            <div class="empty">Brak błędów o tym statusie.</div>
        @else
            <table>
                <thead><tr><th>Błąd</th><th class="num">Wystąpienia</th><th>Ostatnio</th><th>Pierwszy raz</th><th>Środowisko</th></tr></thead>
                <tbody>
                @foreach ($issues as $issue)
                    <tr>
                        <td>
                            <a href="{{ route('laracheck.issues.show', [$issue]) }}"><strong>{{ $issue->exception_class }}</strong></a>
                            @if ($issue->is_regression && $issue->status === 'unresolved')<span class="chip warning">Regresja</span>@endif
                            <div class="muted truncate">{{ $issue->message }}</div>
                            @if ($issue->file)<div class="faint mono truncate">{{ $issue->file }}:{{ $issue->line }}</div>@endif
                        </td>
                        <td class="num">{{ Fmt::num($issue->events_count) }}</td>
                        <td class="faint" style="white-space:nowrap">{{ Fmt::ago($issue->last_seen_at) }}</td>
                        <td class="faint" style="white-space:nowrap">{{ Fmt::ago($issue->first_seen_at) }}</td>
                        <td class="faint">{{ $issue->environment ?? '–' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
    {{ $issues->links('laracheck::pagination') }}
</x-laracheck::layouts.app>
