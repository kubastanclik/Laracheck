<?php

namespace Phpguard\Laracheck\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class AlertRule extends Model
{
    /** Fired immediately during ingestion. */
    public const EVENT_TYPES = ['new_issue', 'regression'];

    /** Evaluated every minute against a time window and a threshold. */
    public const THRESHOLD_TYPES = ['error_count', 'slow_requests', 'failed_jobs', 'failed_scheduled_tasks'];

    public const LABELS = [
        'new_issue' => 'Nowy błąd (pierwsze wystąpienie)',
        'regression' => 'Regresja (rozwiązany błąd wrócił)',
        'error_count' => 'Liczba wyjątków w oknie czasu ≥ próg',
        'slow_requests' => 'p95 czasu odpowiedzi (ms) ≥ próg',
        'failed_jobs' => 'Nieudane joby w oknie czasu ≥ próg',
        'failed_scheduled_tasks' => 'Nieudane zadania crona w oknie czasu ≥ próg',
    ];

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
