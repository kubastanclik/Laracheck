<?php

namespace Phpguard\Laracheck\Alerts;

use Phpguard\Laracheck\Models\AlertRule;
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

                $value = $this->measure($rule, now()->subMinutes($rule->window_minutes));

                if ($value === null || $value < $rule->threshold) {
                    return;
                }

                [$subject, $body, $route] = $this->describe($rule, $value);
                $this->dispatcher->send($rule, $subject, $body, route($route));
                $fired++;
            });

        return $fired;
    }

    private function measure(AlertRule $rule, $since): ?float
    {
        $value = match ($rule->type) {
            'error_count' => Db::table('issue_events')->where('occurred_at', '>=', $since)->count(),
            'slow_requests' => Db::table('request_events')->where('occurred_at', '>=', $since)
                ->value(Stats::percentile('duration_ms', 0.95)),
            'failed_jobs' => Db::table('job_events')->where('status', 'failed')->where('occurred_at', '>=', $since)->count(),
            'failed_scheduled_tasks' => Db::table('scheduled_task_events')->where('status', 'failed')->where('occurred_at', '>=', $since)->count(),
        };

        return $value === null ? null : (float) $value;
    }

    private function describe(AlertRule $rule, float $value): array
    {
        $app = config('app.name');
        $window = I18n::t('last :minutes min', ['minutes' => $rule->window_minutes]);
        $v = rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.');
        $t = rtrim(rtrim(number_format($rule->threshold, 1, '.', ''), '0'), '.');
        $r = ['app' => $app, 'value' => $v, 'threshold' => $t, 'window' => $window];

        return match ($rule->type) {
            'error_count' => [I18n::t(':app: :value exceptions (:window)', $r), I18n::t('Exceptions: :value (threshold :threshold).', $r), 'laracheck.issues.index'],
            'slow_requests' => [I18n::t(':app: slow responses, p95 = :value ms', $r), I18n::t('p95 response time: :value ms (threshold :threshold ms), :window.', $r), 'laracheck.requests.index'],
            'failed_jobs' => [I18n::t(':app: :value failed jobs', $r), I18n::t('Failed jobs: :value (threshold :threshold), :window.', $r), 'laracheck.jobs'],
            'failed_scheduled_tasks' => [I18n::t(':app: :value failed scheduled tasks', $r), I18n::t('Failed scheduled tasks: :value (threshold :threshold), :window.', $r), 'laracheck.scheduled'],
        };
    }
}
