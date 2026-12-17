<?php

namespace Phpguard\Laracheck\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IssueEvent extends Model
{
    public $timestamps = false;

    protected $table = 'laracheck_issue_events';

    /** occurred_at is dateTime(3): keep the milliseconds (session timelines order events by them). */
    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected function casts(): array
    {
        return ['payload' => 'array', 'occurred_at' => 'datetime'];
    }

    public function issue(): BelongsTo
    {
        return $this->belongsTo(Issue::class);
    }
}
