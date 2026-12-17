<?php

namespace Phpguard\Laracheck\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Phpguard\Laracheck\Support\I18n;

class AlertRule extends Model
{
    /** Fired immediately during ingestion. */
    public const EVENT_TYPES = ['new_issue', 'regression'];

    /** Evaluated every minute against a time window and a threshold. */
    public const THRESHOLD_TYPES = ['error_count', 'slow_requests', 'failed_jobs', 'failed_scheduled_tasks'];

    public const LABELS = [
        'new_issue' => 'New issue (first occurrence)',
        'regression' => 'Regression (a resolved issue came back)',
        'error_count' => 'Exceptions in the time window ≥ threshold',
        'slow_requests' => 'p95 response time (ms) ≥ threshold',
        'failed_jobs' => 'Failed jobs in the time window ≥ threshold',
        'failed_scheduled_tasks' => 'Failed scheduled tasks in the time window ≥ threshold',
    ];

    public static function label(string $type): string
    {
        return match ($type) {
            'new_issue' => I18n::t('New issue (first occurrence)'),
            'regression' => I18n::t('Regression (a resolved issue came back)'),
            'error_count' => I18n::t('Exceptions in the time window ≥ threshold'),
            'slow_requests' => I18n::t('p95 response time (ms) ≥ threshold'),
            'failed_jobs' => I18n::t('Failed jobs in the time window ≥ threshold'),
            'failed_scheduled_tasks' => I18n::t('Failed scheduled tasks in the time window ≥ threshold'),
            default => $type,
        };
    }

    protected $table = 'laracheck_alert_rules';

    protected function casts(): array
    {
        return [
            'channels' => 'array',
            'enabled' => 'boolean',
            'threshold' => 'float',
            'last_triggered_at' => 'datetime',
        ];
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
