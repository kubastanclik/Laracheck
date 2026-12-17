@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Support\I18n')
<x-laracheck::layouts.app :period="$period" :title="I18n::t('Overview')" :crumbs="config('app.name')">
    <x-laracheck::tiles>
        <x-laracheck::tile :label="I18n::t('Requests')" :value="Fmt::num($stats['requests'])" />
        <x-laracheck::tile :label="I18n::t('Average time')" :value="Fmt::ms($stats['avg_ms'])" />
        <x-laracheck::tile :label="I18n::t('p95 time')" :value="Fmt::ms($stats['p95_ms'])" />
        <x-laracheck::tile :label="I18n::t('5xx responses')" :value="Fmt::num($stats['server_errors'])" :bad="$stats['server_errors'] > 0" />
        <x-laracheck::tile :label="I18n::t('Exceptions')" :value="Fmt::num($stats['exceptions'])" :bad="$stats['exceptions'] > 0" :hint="$stats['frontend_errors'] ? I18n::t(':count in the browser', ['count' => Fmt::num($stats['frontend_errors'])]) : null" />
        <x-laracheck::tile :label="I18n::t('Failed jobs')" :value="Fmt::num($stats['failed_jobs'])" :bad="$stats['failed_jobs'] > 0" />
        <x-laracheck::tile :label="I18n::t('Failed cron')" :value="Fmt::num($stats['failed_tasks'])" :bad="$stats['failed_tasks'] > 0" />
        <x-laracheck::tile :label="I18n::t('Sessions')" :value="Fmt::num($stats['sessions'])" />
    </x-laracheck::tiles>

    <div class="grid gap-5 lg:grid-cols-3">
        <x-laracheck::panel :title="I18n::t('Requests')" body><x-laracheck::chart :series="$requestSeries" :label="I18n::t('Requests over time')" /></x-laracheck::panel>
        <x-laracheck::panel :title="I18n::t('p95 response time')" body><x-laracheck::chart :series="$durationSeries" unit="ms" :label="I18n::t('p95 response time over time')" /></x-laracheck::panel>
        <x-laracheck::panel :title="I18n::t('Exceptions')" body><x-laracheck::chart :series="$exceptionSeries" tone="critical" :label="I18n::t('Exceptions over time')" /></x-laracheck::panel>
    </div>

    <div class="grid gap-5 lg:grid-cols-2">
        <x-laracheck::panel :title="I18n::t('Open issues')">
            <x-slot:aside><a href="{{ route('laracheck.issues.index') }}" class="text-faint no-underline hover:text-ink">{{ I18n::t('View all') }} →</a></x-slot:aside>
            @forelse ($issues as $issue)
                <a href="{{ route('laracheck.issues.show', [$issue]) }}" class="flex items-start justify-between gap-4 border-b border-line-soft px-5 py-3 no-underline transition last:border-0 hover:bg-sunken/50 hover:text-ink">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2"><x-laracheck::platform :platform="$issue->platform" /><span class="truncate font-medium">{{ class_basename($issue->exception_class) }}</span></div>
                        <div class="mt-0.5 truncate text-[13px] text-muted">{{ $issue->message }}</div>
                    </div>
                    <div class="shrink-0 text-right">
                        <div class="font-medium tabular-nums">{{ Fmt::num($issue->events_count) }}×</div>
                        <div class="text-xs text-faint">{{ Fmt::ago($issue->last_seen_at) }}</div>
                    </div>
                </a>
            @empty
                <x-laracheck::empty :title="I18n::t('No open issues')" :hint="I18n::t('Nothing new broke in the selected period.')" />
            @endforelse
        </x-laracheck::panel>

        <x-laracheck::panel :title="I18n::t('Slowest endpoints')" sub="p95">
            <x-slot:aside><a href="{{ route('laracheck.requests.index', ['sort' => 'p95']) }}" class="text-faint no-underline hover:text-ink">{{ I18n::t('View all') }} →</a></x-slot:aside>
            @if ($slowRoutes->isEmpty())
                <x-laracheck::empty :title="I18n::t('No requests in this period')" />
            @else
                <table class="data">
                    <thead><tr><th>{{ I18n::t('Endpoint') }}</th><th class="num">p95</th><th class="num">{{ I18n::t('Count') }}</th></tr></thead>
                    <tbody>
                    @foreach ($slowRoutes as $r)
                        <tr>
                            <td class="max-w-0 truncate"><a href="{{ route('laracheck.requests.route', ['method' => $r->method, 'route' => $r->route, 'period' => $period->key]) }}" class="no-underline"><span class="method">{{ $r->method }}</span>{{ $r->route ?? I18n::t('(no route)') }}</a></td>
                            <td class="num font-medium">{{ Fmt::ms($r->p95) }}</td>
                            <td class="num text-faint">{{ Fmt::num($r->total) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </x-laracheck::panel>
    </div>
</x-laracheck::layouts.app>
