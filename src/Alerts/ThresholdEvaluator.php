<?php

namespace Phpguard\Laracheck\Alerts;

use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Phpguard\Laracheck\Models\AlertRule;
use Phpguard\Laracheck\Recorder;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Support\I18n;
use Phpguard\Laracheck\Support\Stats;

/**
 * Evaluates time-window rules. Run every minute by the scheduler (laracheck:alerts).
 */
class ThresholdEvaluator
{
    public function __construct(private AlertDispatcher $dispatcher) {}

    /** @return int number of rules that fired */
    public function evaluate(): int
    {
        $fired = 0;

        AlertRule::where('enabled', true)
            ->whereIn('type', AlertRule::THRESHOLD_TYPES)
            ->each(function (AlertRule $rule) use (&$fired) {
                if ($rule->isCoolingDown() || $rule->threshold === null) {
                    return;
                }

                [$value, $url, $extra] = $this->measure($rule, now()->subMinutes($rule->window_minutes)) + [null, null, []];

                if ($value === null || $value < $rule->threshold) {
                    return;
                }

                [$subject, $body] = $this->describe($rule, (float) $value, $extra);
                $this->dispatcher->send($rule, $subject, $body, $url);
                $fired++;
            });

        return $fired;
    }

    /** @return array{0: float|int|null, 1: string, 2?: array} value, link for the notification, extra text replacements */
    private function measure(AlertRule $rule, CarbonInterface $since): array
    {
        $in = fn (string $table) => Db::table($table)->where('occurred_at', '>=', $since);

        return match ($rule->type) {
            'error_count' => [$this->issueEvents($rule, $since)->count(), route('laracheck.issues.index', array_filter(['platform' => $rule->filter('platform')]))],

            'issue_spike' => $this->issueSpike($rule, $since),

            'slow_requests' => [$this->route($rule, $in('request_events'))->value(Stats::percentile('duration_ms', 0.95)), route('laracheck.requests.index')],

            'error_rate' => $this->errorRate($rule, $in('request_events')),

            'web_vitals' => $this->webVitals($rule, $in('web_vitals')),

            'slow_queries' => [$this->sql($rule, $in('query_events'))->where('duration_ms', '>=', (float) $rule->filter('duration_ms'))->count(),
                route('laracheck.queries.list', ['kind' => 'slow', 'q' => $rule->filter('sql') ?? $rule->filter('table')])],

            'table_queries' => [$this->sql($rule, $in('query_events'))->count(),
                route('laracheck.queries.list', ['kind' => 'all', 'q' => $rule->filter('table')])],

            'n_plus_one' => [Db::connection()->query()->fromSub(
                $this->sql($rule, $in('query_events'))->select('sql_hash', 'trace_id')->groupBy('sql_hash', 'trace_id')
                    ->havingRaw('count(*) >= ?', [(int) config('laracheck.n_plus_one_threshold', 5)]), 'r')->count(),
                route('laracheck.queries.list', ['kind' => 'n-plus-one', 'q' => $rule->filter('sql') ?? $rule->filter('table')])],

            'failed_jobs' => [Db::search($in('job_events')->where('status', 'failed'), ['job'], $rule->filter('job'))->count(),
                route('laracheck.jobs', array_filter(['q' => $rule->filter('job')]))],

            'failed_scheduled_tasks' => [Db::search($in('scheduled_task_events')->where('status', 'failed'), ['task'], $rule->filter('task'))->count(),
                route('laracheck.scheduled', array_filter(['q' => $rule->filter('task')]))],

            'log_count' => [Db::search($in('logs'), ['message'], $rule->filter('message'))
                ->whereIn('level', array_slice(Recorder::LOG_LEVELS, (int) array_search($rule->filter('level') ?? 'error', Recorder::LOG_LEVELS, true)))->count(),
                route('laracheck.logs', array_filter(['level' => $rule->filter('level') ?? 'error', 'q' => $rule->filter('message')]))],

            'missed_scheduled_tasks' => [Db::search($in('scheduled_task_events')->where('status', 'missed'), ['task'], $rule->filter('task'))->count(),
                route('laracheck.scheduled', array_filter(['q' => $rule->filter('task')]))],

            'failed_outgoing' => [Db::search($in('outgoing_request_events'), ['host', 'url'], $rule->filter('host'))
                ->where(fn ($q) => $q->where('failed', true)->orWhere('status_code', '>=', 500))->count(),
                route('laracheck.outgoing', array_filter(['q' => $rule->filter('host')]))],

            'failed_notifications' => [Db::search($in('notification_events')->where('failed', true), ['name', 'channel'], $rule->filter('name'))->count(),
                route('laracheck.notifications', array_filter(['q' => $rule->filter('name')]))],

            default => [null, route('laracheck.alerts.index')],
        };
    }

    /** Issue events in the window, through the platform / message filters. */
    private function issueEvents(AlertRule $rule, CarbonInterface $since): Builder
    {
        return Db::search(Db::table('issue_events as e')->join(Db::name('issues').' as i', 'i.id', '=', 'e.issue_id')
            ->where('e.occurred_at', '>=', $since)
            ->when($rule->filter('platform'), fn ($q, $platform) => $q->where('i.platform', $platform)),
            ['i.exception_class', 'i.message'], $rule->filter('message'));
    }

    private function issueSpike(AlertRule $rule, CarbonInterface $since): array
    {
        $top = $this->issueEvents($rule, $since)
            ->select('e.issue_id', 'i.exception_class')->selectRaw('count(*) as total')
            ->groupBy('e.issue_id', 'i.exception_class')->orderByDesc('total')->first();

        return $top
            ? [(int) $top->total, route('laracheck.issues.show', $top->issue_id), ['class' => $top->exception_class]]
            : [null, route('laracheck.issues.index')];
    }

    private function webVitals(AlertRule $rule, Builder $vitals): array
    {
        $metric = (string) $rule->filter('metric');
        if (! array_key_exists($metric, \Phpguard\Laracheck\Browser\BrowserIngest::VITALS)) {
            return [null, route('laracheck.vitals')];
        }

        return [Db::search($vitals, ['path', 'url'], $rule->filter('route'))->value(Stats::percentile($metric, 0.75)),
            route('laracheck.vitals', array_filter(['q' => $rule->filter('route')])), ['metric' => strtoupper($metric)]];
    }

    private function errorRate(AlertRule $rule, Builder $requests): array
    {
        $row = $this->route($rule, $requests)
            ->selectRaw('count(*) as total, sum(case when status_code >= 500 then 1 else 0 end) as failed')->first();

        return [(int) ($row->total ?? 0) > 0 ? round(100 * (int) $row->failed / (int) $row->total, 1) : null, route('laracheck.requests.index')];
    }

    private function route(AlertRule $rule, Builder $requests): Builder
    {
        return Db::search($requests, ['route', 'url'], $rule->filter('route'));
    }

    private function sql(AlertRule $rule, Builder $queries): Builder
    {
        if ($table = $rule->filter('table')) {
            Db::touchesTable($queries, (string) $table);
        }

        return Db::search($queries, ['statement'], $rule->filter('sql'));
    }

    private function describe(AlertRule $rule, float $value, array $extra): array
    {
        $number = fn (float $n) => rtrim(rtrim(number_format($n, 1, '.', ''), '0'), '.');
        $r = $extra + [
            'app' => config('app.name'),
            'value' => $number($value),
            'threshold' => $number((float) $rule->threshold),
            'window' => I18n::t('last :minutes min', ['minutes' => $rule->window_minutes]),
            'ms' => $number((float) $rule->filter('duration_ms')),
            'table' => (string) $rule->filter('table'),
        ];
        $errors = match ($rule->filter('platform')) {
            'javascript' => I18n::t('JavaScript errors'),
            'php' => I18n::t('PHP exceptions'),
            default => I18n::t('Errors'),
        };

        [$subject, $body] = match ($rule->type) {
            'error_count' => [I18n::t(':app: :value errors (:window)', $r), $errors.': '.I18n::t(':value (threshold :threshold), :window.', $r)],
            'issue_spike' => [I18n::t(':app: :class occurred :value times', $r), I18n::t('One issue occurred :value times (threshold :threshold), :window.', $r)],
            'slow_requests' => [I18n::t(':app: slow responses, p95 = :value ms', $r), I18n::t('p95 response time: :value ms (threshold :threshold ms), :window.', $r)],
            'web_vitals' => [I18n::t(':app: p75 :metric = :value', $r), I18n::t('p75 :metric: :value (threshold :threshold), :window.', $r)],
            'error_rate' => [I18n::t(':app: :value% of responses are 5xx', $r), I18n::t('5xx responses: :value% (threshold :threshold%), :window.', $r)],
            'slow_queries' => [I18n::t(':app: :value slow SQL queries', $r), I18n::t('Queries slower than :ms ms: :value (threshold :threshold), :window.', $r)],
            'table_queries' => [I18n::t(':app: :value queries to :table', $r), I18n::t('Queries to table :table: :value (threshold :threshold), :window.', $r)],
            'n_plus_one' => [I18n::t(':app: :value N+1 queries', $r), I18n::t('Requests or jobs with an N+1 query: :value (threshold :threshold), :window.', $r)],
            'failed_jobs' => [I18n::t(':app: :value failed jobs', $r), I18n::t('Failed jobs: :value (threshold :threshold), :window.', $r)],
            'failed_scheduled_tasks' => [I18n::t(':app: :value failed scheduled tasks', $r), I18n::t('Failed scheduled tasks: :value (threshold :threshold), :window.', $r)],
            'log_count' => [I18n::t(':app: :value log messages', $r), I18n::t('Log messages: :value (threshold :threshold), :window.', $r)],
            'missed_scheduled_tasks' => [I18n::t(':app: :value scheduled runs missed', $r), I18n::t('Scheduled tasks that did not run when due: :value (threshold :threshold), :window.', $r)],
            'failed_outgoing' => [I18n::t(':app: :value failed HTTP calls', $r), I18n::t('Failed outgoing HTTP calls: :value (threshold :threshold), :window.', $r)],
            'failed_notifications' => [I18n::t(':app: :value failed mail or notifications', $r), I18n::t('Failed mail or notifications: :value (threshold :threshold), :window.', $r)],
        };

        if ($filters = $rule->filterSummary()) {
            $body .= "\n".I18n::t('Filters').': '.implode(', ', $filters);
        }

        return [$subject, $body];
    }
}
