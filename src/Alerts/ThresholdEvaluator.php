<?php

namespace Phpguard\Laracheck\Alerts;

use Phpguard\Laracheck\Models\AlertRule;
use Phpguard\Laracheck\Support\Db;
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
        $window = "ostatnie {$rule->window_minutes} min";
        $v = rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.');
        $t = rtrim(rtrim(number_format($rule->threshold, 1, '.', ''), '0'), '.');

        return match ($rule->type) {
            'error_count' => ["{$app}: {$v} wyjątków ({$window})", "Liczba wyjątków: {$v} (próg {$t}).", 'laracheck.issues.index'],
            'slow_requests' => ["{$app}: wolne odpowiedzi, p95 = {$v} ms", "p95 czasu odpowiedzi: {$v} ms (próg {$t} ms), {$window}.", 'laracheck.requests.index'],
            'failed_jobs' => ["{$app}: {$v} nieudanych jobów", "Nieudane joby: {$v} (próg {$t}), {$window}.", 'laracheck.jobs'],
            'failed_scheduled_tasks' => ["{$app}: {$v} nieudanych zadań crona", "Nieudane zadania schedulera: {$v} (próg {$t}), {$window}.", 'laracheck.scheduled'],
        };
    }
}
