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

    /**
     * Queries whose (normalized) statement reads or writes $table: "orders", `orders`, [orders] or a bare
     * orders between spaces, commas or brackets. Not orders_archive, not payment_orders.
     */
    public static function touchesTable(Builder $query, string $table, string $column = 'statement'): Builder
    {
        $t = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($table));
        $patterns = ["%\"{$t}\"%", "%`{$t}`%", "%[{$t}]%", "% {$t} %", "% {$t}", "% {$t},%", "% {$t})%", "%({$t} %", "%.{$t} %"];

        return $query->where(function ($query) use ($patterns, $column) {
            $wrapped = $query->getGrammar()->wrap($column);
            foreach ($patterns as $pattern) {
                $query->orWhereRaw("lower({$wrapped}) like ? escape '!'", [$pattern]);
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
            // after a package update with new migrations the dashboard offers to run them
            return self::connection()->getSchemaBuilder()->hasTable(self::name('issues')) && self::pendingMigrations() === [];
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * laracheck migrations not run yet. They may be recorded in the migrations table of the app's default
     * connection (php artisan migrate) or of the laracheck connection (laracheck:install).
     *
     * @return list<string>
     */
    public static function pendingMigrations(): array
    {
        $files = array_map(fn ($file) => basename($file, '.php'), glob(self::migrationsPath().'/*.php') ?: []);
        sort($files);

        $table = config('database.migrations');
        $table = is_array($table) ? ($table['table'] ?? 'migrations') : ($table ?: 'migrations');

        $ran = [];
        foreach (array_unique([config('database.default'), self::connectionName() ?? config('database.default')]) as $name) {
            try {
                $connection = BaseDb::connection($name);
                if ($connection->getSchemaBuilder()->hasTable($table)) {
                    $ran = [...$ran, ...$connection->table($table)->where('migration', 'like', '%laracheck%')->pluck('migration')->all()];
                }
            } catch (\Throwable) {
                // no such database yet
            }
        }

        return array_values(array_diff($files, $ran));
    }

    public static function migrationsPath(): string
    {
        return dirname(__DIR__, 2).'/database/migrations';
    }
}
