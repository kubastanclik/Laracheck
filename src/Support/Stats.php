<?php

namespace Phpguard\Laracheck\Support;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;
use Pdo\Sqlite;

/**
 * Driver-aware SQL for percentiles and time buckets on PostgreSQL, MySQL/MariaDB and SQLite.
 *
 * Times are stored as wall-clock strings in the app timezone (like Laravel's own timestamps). Buckets are
 * "wall-clock epochs": the stored time read as if it were UTC. Period::buckets() produces the same keys.
 */
class Stats
{
    /** @var \WeakMap<\PDO, true> connections whose GROUP_CONCAT limit was already raised */
    private static ?\WeakMap $prepared = null;

    public static function percentile(string $column, float $p, ?Connection $connection = null): Expression
    {
        $connection ??= Db::connection();
        $p = max(0.0, min(1.0, $p));

        return new Expression(match ($connection->getDriverName()) {
            'pgsql' => "percentile_cont({$p}) within group (order by {$column})",
            'sqlite' => "percentile({$column}, {$p})",
            'mysql', 'mariadb' => self::mysqlPercentile($connection, $column, $p),
            default => "max({$column})", // unsupported driver: conservative upper bound
        });
    }

    public static function percentileSql(string $column, float $p): string
    {
        $connection = Db::connection();

        return (string) self::percentile($column, $p, $connection)->getValue($connection->getQueryGrammar());
    }

    /** SQL for the wall-clock epoch start of the bucket a row falls in. */
    public static function bucket(string $column, int $seconds, ?Connection $connection = null): Expression
    {
        $connection ??= Db::connection();

        return new Expression(match ($connection->getDriverName()) {
            'pgsql' => "(floor(extract(epoch from {$column}) / {$seconds}) * {$seconds})::bigint",
            'sqlite' => "(cast(strftime('%s', {$column}) as integer) / {$seconds}) * {$seconds}",
            default => "floor(timestampdiff(second, '1970-01-01 00:00:00', {$column}) / {$seconds}) * {$seconds}",
        });
    }

    /**
     * Time series for a chart: [[bucket, value], ...] with empty buckets filled with 0.
     */
    public static function series(Builder $query, Period $period, string $column = 'occurred_at', string $aggregate = 'count(*)'): array
    {
        $connection = $query->getConnection();
        $bucket = self::bucket($column, $period->bucketSeconds, $connection)->getValue($query->getGrammar());

        $rows = $query->selectRaw("{$bucket} as bucket, {$aggregate} as value")->groupBy('bucket')->pluck('value', 'bucket');

        $values = [];
        foreach ($rows as $key => $value) {
            $values[(int) $key] = (float) $value;
        }

        return array_map(fn (int $ts) => [$ts, $values[$ts] ?? 0.0], $period->buckets());
    }

    /**
     * MySQL has no percentile aggregate: take the nearest-rank value from the sorted GROUP_CONCAT list.
     */
    private static function mysqlPercentile(Connection $connection, string $column, float $p): string
    {
        self::$prepared ??= new \WeakMap;
        $pdo = $connection->getPdo();
        if (! isset(self::$prepared[$pdo])) {
            $connection->statement('SET SESSION group_concat_max_len = 67108864');
            self::$prepared[$pdo] = true;
        }

        return "(substring_index(substring_index(group_concat(round({$column}, 3) order by {$column} separator ','), ',', "
            ."greatest(1, ceil({$p} * count({$column})))), ',', -1) + 0)";
    }

    public static function registerSqliteFunctions(\PDO $pdo): void
    {
        $step = function (mixed $context, int $row, mixed $value, mixed $p) {
            $context ??= ['values' => [], 'p' => (float) $p];
            if ($value !== null) {
                $context['values'][] = (float) $value;
            }

            return $context;
        };

        $final = function (mixed $context) {
            if (! $context || $context['values'] === []) {
                return null;
            }

            return self::interpolate($context['values'], $context['p']);
        };

        if (class_exists(Sqlite::class) && $pdo instanceof Sqlite) {
            $pdo->createAggregate('percentile', $step, $final, 2);
        } elseif (method_exists($pdo, 'sqliteCreateAggregate')) {
            $pdo->sqliteCreateAggregate('percentile', $step, $final, 2);
        }
    }

    /** Linear interpolation, same definition as PostgreSQL percentile_cont. */
    public static function interpolate(array $values, float $p): float
    {
        sort($values);
        $index = $p * (count($values) - 1);
        $lower = (int) floor($index);
        $upper = (int) ceil($index);

        return $values[$lower] + ($values[$upper] - $values[$lower]) * ($index - $lower);
    }
}
