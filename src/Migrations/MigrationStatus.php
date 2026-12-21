<?php

namespace Phpguard\Laracheck\Migrations;

use Throwable;

/**
 * The app's migrations compared with its migrations table, like php artisan migrate:status: what was
 * deployed but never run, and what ran but whose file is gone.
 */
class MigrationStatus
{
    /**
     * @return array{available: bool, error: ?string, pending: list<string>, missing: list<string>, ran: int, last_batch: ?int, last_batch_migrations: list<string>}
     */
    public static function read(): array
    {
        $empty = ['available' => false, 'error' => null, 'pending' => [], 'missing' => [], 'ran' => 0, 'last_batch' => null, 'last_batch_migrations' => []];

        try {
            $migrator = app('migrator');
            if (! $migrator->repositoryExists()) {
                return ['error' => 'no migrations table'] + $empty;
            }

            $files = $migrator->getMigrationFiles(array_merge([database_path('migrations')], $migrator->paths()));
            $repository = $migrator->getRepository();
            $batches = $repository->getMigrationBatches(); // name => batch
            $ran = array_keys($batches);
            $lastBatch = $batches ? max($batches) : null;

            $pending = array_values(array_diff(array_keys($files), $ran));
            sort($pending);
            $missing = array_values(array_diff($ran, array_keys($files)));
            sort($missing);

            return [
                'available' => true,
                'error' => null,
                'pending' => $pending,
                'missing' => $missing,
                'ran' => count($ran),
                'last_batch' => $lastBatch,
                'last_batch_migrations' => $lastBatch === null ? [] : array_values(array_keys(array_filter($batches, fn ($b) => $b === $lastBatch))),
            ];
        } catch (Throwable $e) {
            return ['error' => mb_substr($e->getMessage(), 0, 300)] + $empty;
        }
    }
}
