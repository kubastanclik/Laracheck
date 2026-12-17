@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Support\I18n')
<x-laracheck::layouts.app :period="$period" :title="I18n::t('Queues & jobs')" :crumbs="config('app.name')">
    <x-slot:actions><x-laracheck::search :value="$search" :placeholder="I18n::t('Filter by job, queue or error…')" /></x-slot:actions>
    <div class="grid gap-5 lg:grid-cols-2">
        <x-laracheck::panel :title="I18n::t('Processed jobs')" body><x-laracheck::chart :series="$series" :label="I18n::t('Number of jobs')" /></x-laracheck::panel>
        <x-laracheck::panel :title="I18n::t('Failed jobs')" body><x-laracheck::chart :series="$failedSeries" tone="critical" :label="I18n::t('Number of failed jobs')" /></x-laracheck::panel>
    </div>
    <x-laracheck::panel :title="I18n::t('Jobs')">
        @if ($jobs->isEmpty())
            <x-laracheck::empty :title="$search ? I18n::t('Nothing matches “:term”.', ['term' => $search]) : I18n::t('No jobs in this period')" :hint="$search ? null : I18n::t('Jobs show up once a worker (php artisan queue:work) processes them.')" />
        @else
            <div class="overflow-x-auto">
                <table class="data">
                    <thead><tr><th>Job</th><th class="num">{{ I18n::t('Total') }}</th><th class="num">OK</th><th class="num">{{ I18n::t('Retried') }}</th><th class="num">{{ I18n::t('Failed') }}</th><th class="num">{{ I18n::t('Average') }}</th><th class="num">p95</th></tr></thead>
                    <tbody>
                    @foreach ($jobs as $j)
                        <tr>
                            <td class="mono w-full">{{ $j->job }}</td>
                            <td class="num font-medium">{{ Fmt::num($j->total) }}</td>
                            <td class="num">{{ Fmt::num($j->processed) }}</td>
                            <td class="num"><x-laracheck::count :value="$j->released" tone="warning" /></td>
                            <td class="num"><x-laracheck::count :value="$j->failed" /></td>
                            <td class="num">{{ Fmt::ms($j->avg_ms) }}</td>
                            <td class="num">{{ Fmt::ms($j->p95) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-laracheck::panel>
    <x-laracheck::panel :title="I18n::t('Recent failures')">
        @if ($failures->isEmpty())
            <x-laracheck::empty :title="I18n::t('No failed jobs')" />
        @else
            <div class="overflow-x-auto">
                <table class="data">
                    <thead><tr><th>{{ I18n::t('Time') }}</th><th>Job</th><th>{{ I18n::t('Queue') }}</th><th class="num">{{ I18n::t('Attempt') }}</th><th>{{ I18n::t('Error') }}</th></tr></thead>
                    <tbody>
                    @foreach ($failures as $f)
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('laracheck.traces.show', [$f->trace_id]) }}" class="tabular-nums">{{ Fmt::time($f->occurred_at) }}</a></td>
                            <td class="mono">{{ $f->job }}</td>
                            <td class="whitespace-nowrap text-faint">{{ $f->connection }}:{{ $f->queue }}</td>
                            <td class="num">{{ $f->attempt }}</td>
                            <td class="min-w-64 text-critical">{{ Str::limit($f->exception, 200) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-laracheck::panel>
</x-laracheck::layouts.app>
