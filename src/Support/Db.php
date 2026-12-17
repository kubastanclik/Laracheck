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

    /**
     * Case-insensitive "contains" filter over several columns. % and _ typed by the user match literally
     * ("!" is the escape character: the one that behaves the same on every supported database).
     */
    public static function search(Builder|\Illuminate\Database\Eloquent\Builder $query, array $columns, ?string $term): Builder|\Illuminate\Database\Eloquent\Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';

        return $query->where(function ($query) use ($columns, $like) {
            foreach ($columns as $column) {
                $query->orWhereRaw('lower('.$query->getGrammar()->wrap($column).") like ? escape '!'", [$like]);
            }
        });
    }

    public static function name(string $table): string
    {
        return self::PREFIX.$table;
    }

    public static function installed(): bool
    {
        try {
            $schema = self::connection()->getSchemaBuilder();

            // the newest migration's table: after a package update the dashboard offers to run it
            return $schema->hasTable(self::name('issues')) && $schema->hasTable(self::name('browser_sessions'));
        } catch (\Throwable) {
            return false;
        }
    }

    public static function migrationsPath(): string
    {
        return dirname(__DIR__, 2).'/database/migrations';
    }
}
