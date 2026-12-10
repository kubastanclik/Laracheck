<?php

namespace Phpguard\Laracheck\Models;

class RequestEvent extends Model
{
    public $timestamps = false;

    protected $table = 'laracheck_request_events';

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }
}
