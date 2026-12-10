<?php

namespace Phpguard\Laracheck\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlertNotification extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'laracheck_alert_notifications';

    public function rule(): BelongsTo
    {
        return $this->belongsTo(AlertRule::class, 'alert_rule_id');
    }
}
