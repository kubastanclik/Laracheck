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
        ];
    }

    public function events(): HasMany
    {
        return $this->hasMany(IssueEvent::class);
    }
}
