<?php

namespace Phpguard\Laracheck\Models;

use Illuminate\Database\Eloquent\Model as Eloquent;
use Phpguard\Laracheck\Support\Db;

abstract class Model extends Eloquent
{
    protected $guarded = [];

    public function getConnectionName()
    {
        return Db::connectionName();
    }
}
