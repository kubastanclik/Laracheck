<?php

namespace Phpguard\Laracheck\Support;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB as BaseDb;

/**
 * Access to laracheck's own tables on the configured connection (laracheck.connection, default: app default).
 */
class Db
{
    public const PREFIX = 'laracheck_';

    public static function connectionName(): ?string
    {
        return config('laracheck.connection') ?: null;
    }

    public static function connection(): Connection
    {
        return BaseDb::connection(self::connectionName());
    }

    /** Query builder for one of our tables, given without prefix: Db::table('issues'). */
    public static function table(string $table): Builder
    {
        return self::connection()->table(self::name($table));
    }

    public static function name(string $table): string
    {
        return self::PREFIX.$table;
    }

    public static function installed(): bool
    {
        try {
            return self::connection()->getSchemaBuilder()->hasTable(self::name('issues'));
        } catch (\Throwable) {
            return false;
        }
    }

    public static function migrationsPath(): string
    {
        return dirname(__DIR__, 2).'/database/migrations';
    }
}
