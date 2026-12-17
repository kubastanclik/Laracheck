<?php

namespace Phpguard\Laracheck\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An issue's history: comments, status changes, assignments, linked tickets. */
class IssueActivity extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'laracheck_issue_activities';

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function issue(): BelongsTo
    {
        return $this->belongsTo(Issue::class);
    }

    public static function log(Issue $issue, string $type, ?string $body = null, ?string $author = null): void
    {
        $issue->activities()->create(['type' => $type, 'body' => $body, 'author' => $author]);
    }
}
