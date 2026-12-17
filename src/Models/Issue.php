<?php

namespace Phpguard\Laracheck\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Issue extends Model
{
    public const STATUSES = ['unresolved', 'resolved', 'ignored'];

    /** php: server-side exceptions; javascript: errors reported by the browser SDK. */
    public const PLATFORMS = ['php', 'javascript'];

    protected $table = 'laracheck_issues';

    protected function casts(): array
    {
        return [
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'resolved_at' => 'datetime',
            'is_regression' => 'boolean',
            'events_count' => 'integer',
            'snooze_until' => 'datetime',
            'snooze_until_events' => 'integer',
        ];
    }

    public function events(): HasMany
    {
        return $this->hasMany(IssueEvent::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(IssueActivity::class);
    }

    /** Ignored "for 24 hours" / "until 100 more events": is that over now? */
    public function snoozeIsOver(): bool
    {
        return $this->status === 'ignored'
            && (($this->snooze_until !== null && $this->snooze_until->isPast())
                || ($this->snooze_until_events !== null && $this->events_count >= $this->snooze_until_events));
    }
}
