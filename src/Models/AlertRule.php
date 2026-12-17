<?php

namespace Phpguard\Laracheck\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Phpguard\Laracheck\Support\I18n;

class AlertRule extends Model
{
    /**
     * Every rule type: when it is checked, what its threshold means and which filters it takes.
     *  - event: checked right when an exception is stored;
     *  - threshold: checked every minute (laracheck:alerts) against a time window.
     */
    public const TYPES = [
        'new_issue' => ['group' => 'errors', 'kind' => 'event', 'filters' => ['platform', 'message']],
        'regression' => ['group' => 'errors', 'kind' => 'event', 'filters' => ['platform', 'message']],
        'error_count' => ['group' => 'errors', 'kind' => 'threshold', 'unit' => 'count', 'filters' => ['platform', 'message']],
        'issue_spike' => ['group' => 'errors', 'kind' => 'threshold', 'unit' => 'count', 'filters' => ['platform', 'message']],
        'slow_requests' => ['group' => 'requests', 'kind' => 'threshold', 'unit' => 'ms', 'filters' => ['route']],
        'error_rate' => ['group' => 'requests', 'kind' => 'threshold', 'unit' => 'percent', 'filters' => ['route']],
        'web_vitals' => ['group' => 'requests', 'kind' => 'threshold', 'unit' => 'vital', 'filters' => ['metric', 'route'], 'required' => ['metric']],
        'slow_queries' => ['group' => 'database', 'kind' => 'threshold', 'unit' => 'count', 'filters' => ['duration_ms', 'table', 'sql'], 'required' => ['duration_ms']],
        'table_queries' => ['group' => 'database', 'kind' => 'threshold', 'unit' => 'count', 'filters' => ['table', 'sql'], 'required' => ['table']],
        'n_plus_one' => ['group' => 'database', 'kind' => 'threshold', 'unit' => 'count', 'filters' => ['table', 'sql']],
        'log_count' => ['group' => 'background', 'kind' => 'threshold', 'unit' => 'count', 'filters' => ['level', 'message']],
        'failed_jobs' => ['group' => 'background', 'kind' => 'threshold', 'unit' => 'count', 'filters' => ['job']],
        'failed_scheduled_tasks' => ['group' => 'background', 'kind' => 'threshold', 'unit' => 'count', 'filters' => ['task']],
        'missed_scheduled_tasks' => ['group' => 'background', 'kind' => 'threshold', 'unit' => 'count', 'filters' => ['task']],
        'scheduler_down' => ['group' => 'background', 'kind' => 'event', 'filters' => []],
        'failed_outgoing' => ['group' => 'background', 'kind' => 'threshold', 'unit' => 'count', 'filters' => ['host']],
        'failed_notifications' => ['group' => 'background', 'kind' => 'threshold', 'unit' => 'count', 'filters' => ['name']],
    ];

    /** Fired immediately during ingestion. */
    public const EVENT_TYPES = ['new_issue', 'regression', 'scheduler_down'];

    /** Evaluated every minute against a time window and a threshold. */
    public const THRESHOLD_TYPES = ['error_count', 'issue_spike', 'slow_requests', 'error_rate', 'slow_queries', 'table_queries',
        'n_plus_one', 'web_vitals', 'log_count', 'failed_jobs', 'failed_scheduled_tasks', 'missed_scheduled_tasks', 'failed_outgoing', 'failed_notifications'];

    public const LABELS = [
        'new_issue' => 'New issue (first occurrence)',
        'regression' => 'Regression (a resolved issue came back)',
        'error_count' => 'Errors in the time window ≥ threshold',
        'issue_spike' => 'One issue repeats ≥ threshold times in the window',
        'slow_requests' => 'p95 response time (ms) ≥ threshold',
        'error_rate' => 'Share of 5xx responses (%) ≥ threshold',
        'web_vitals' => 'Core Web Vital (p75) ≥ threshold',
        'slow_queries' => 'Slow SQL queries in the window ≥ threshold',
        'table_queries' => 'Queries to a table in the window ≥ threshold',
        'n_plus_one' => 'N+1 queries in the window ≥ threshold',
        'log_count' => 'Log messages in the window ≥ threshold',
        'failed_jobs' => 'Failed jobs in the time window ≥ threshold',
        'failed_scheduled_tasks' => 'Failed scheduled tasks in the time window ≥ threshold',
        'missed_scheduled_tasks' => 'Scheduled tasks that did not run when due ≥ threshold',
        'scheduler_down' => 'The scheduler stopped running (cron)',
        'failed_outgoing' => 'Failed outgoing HTTP calls in the window ≥ threshold',
        'failed_notifications' => 'Failed mail or notifications in the window ≥ threshold',
    ];

    /** Every filter a rule can have; which ones apply depends on the type (TYPES). */
    public const FILTERS = ['platform', 'level', 'message', 'metric', 'route', 'duration_ms', 'table', 'sql', 'job', 'task', 'host', 'name'];

    protected $table = 'laracheck_alert_rules';

    protected function casts(): array
    {
        return [
            'channels' => 'array',
            'filters' => 'array',
            'enabled' => 'boolean',
            'threshold' => 'float',
            'last_triggered_at' => 'datetime',
        ];
    }

    public static function label(string $type): string
    {
        return match ($type) {
            'new_issue' => I18n::t('New issue (first occurrence)'),
            'regression' => I18n::t('Regression (a resolved issue came back)'),
            'error_count' => I18n::t('Errors in the time window ≥ threshold'),
            'issue_spike' => I18n::t('One issue repeats ≥ threshold times in the window'),
            'slow_requests' => I18n::t('p95 response time (ms) ≥ threshold'),
            'error_rate' => I18n::t('Share of 5xx responses (%) ≥ threshold'),
            'web_vitals' => I18n::t('Core Web Vital (p75) ≥ threshold'),
            'slow_queries' => I18n::t('Slow SQL queries in the window ≥ threshold'),
            'table_queries' => I18n::t('Queries to a table in the window ≥ threshold'),
            'n_plus_one' => I18n::t('N+1 queries in the window ≥ threshold'),
            'log_count' => I18n::t('Log messages in the window ≥ threshold'),
            'failed_jobs' => I18n::t('Failed jobs in the time window ≥ threshold'),
            'failed_scheduled_tasks' => I18n::t('Failed scheduled tasks in the time window ≥ threshold'),
            'missed_scheduled_tasks' => I18n::t('Scheduled tasks that did not run when due ≥ threshold'),
            'scheduler_down' => I18n::t('The scheduler stopped running (cron)'),
            'failed_outgoing' => I18n::t('Failed outgoing HTTP calls in the window ≥ threshold'),
            'failed_notifications' => I18n::t('Failed mail or notifications in the window ≥ threshold'),
            default => $type,
        };
    }

    public static function groupLabel(string $group): string
    {
        return match ($group) {
            'errors' => I18n::t('Errors (backend and frontend)'),
            'requests' => I18n::t('Requests'),
            'database' => I18n::t('Database'),
            'background' => I18n::t('Queues, cron and integrations'),
            default => $group,
        };
    }

    public function filter(string $key): mixed
    {
        $value = ($this->filters ?? [])[$key] ?? null;

        return $value === '' ? null : $value;
    }

    /** Short human description of the filters ("frontend · table orders · ≥ 300 ms"). */
    public function filterSummary(): array
    {
        $parts = [];
        foreach ($this->filters ?? [] as $key => $value) {
            $parts[] = match ($key) {
                'platform' => $value === 'javascript' ? I18n::t('frontend (JavaScript)') : I18n::t('backend (PHP)'),
                'duration_ms' => I18n::t('slower than :ms ms', ['ms' => rtrim(rtrim(number_format((float) $value, 1, '.', ''), '0'), '.')]),
                'table' => I18n::t('table :value', ['value' => $value]),
                'metric' => strtoupper((string) $value),
                'level' => I18n::t('level :value or worse', ['value' => $value]),
                'message' => I18n::t('message contains “:value”', ['value' => $value]),
                default => $key.': '.$value,
            };
        }

        return $parts;
    }

    /** Event rules: does this issue pass the platform / message filters? */
    public function matchesIssue(Issue $issue): bool
    {
        if (($platform = $this->filter('platform')) && $issue->platform !== $platform) {
            return false;
        }

        $message = $this->filter('message');

        return ! $message || str_contains(mb_strtolower($issue->exception_class.' '.$issue->message), mb_strtolower((string) $message));
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(AlertNotification::class);
    }

    public function isCoolingDown(): bool
    {
        return $this->last_triggered_at !== null
            && $this->last_triggered_at->gt(now()->subMinutes($this->cooldown_minutes));
    }
}
