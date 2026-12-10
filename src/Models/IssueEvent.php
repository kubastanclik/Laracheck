<?php

namespace Phpguard\Laracheck\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IssueEvent extends Model
{
    public $timestamps = false;

    protected $table = 'laracheck_issue_events';

    protected function casts(): array
    {
        return ['payload' => 'array', 'occurred_at' => 'datetime'];
    }

    public function issue(): BelongsTo
    {
        return $this->belongsTo(Issue::class);
    }
}
