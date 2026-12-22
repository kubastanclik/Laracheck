<?php

namespace Phpguard\Laracheck\Migrations;

use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Events\MigrationEnded;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\MigrationsStarted;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Database\Events\NoPendingMigrations;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Str;
use Phpguard\Laracheck\Recorder;
use Phpguard\Laracheck\Storage\SqlNormalizer;
use Throwable;

/**
 * Follows php artisan migrate (and rollback, fresh, refresh, reset, or a migration run from code) through
 * Laravel's migration events. One run = one MigrationsStarted ... MigrationsEnded pair; it is stored as
 * soon as it ends, fails, or the process stops.
 */
class MigrationMonitor
{
    private const MAX_STATEMENTS = 20;

    /** The migrate* command being run, with the options that matter. */
    private ?array $command = null;

    private ?array $run = null;

    private ?int $step = null;

    public function __construct(private Recorder $recorder) {}

    public function subscribe(Dispatcher $events): array
    {
        return [
            CommandStarting::class => 'commandStarting',
            CommandFinished::class => 'commandFinished',
            MigrationsStarted::class => 'migrationsStarted',
            MigrationStarted::class => 'migrationStarted',
            MigrationEnded::class => 'migrationEnded',
            MigrationsEnded::class => 'migrationsEnded',
            NoPendingMigrations::class => 'noPendingMigrations',
            QueryExecuted::class => 'queryExecuted',
            // newer Laravel versions only: listened to by name so older ones simply never fire them
            'Illuminate\Database\Events\MigrationFailed' => 'migrationFailed',
            'Illuminate\Database\Events\MigrationSkipped' => 'migrationSkipped',
        ];
    }

    private function enabled(): bool
    {
        return (bool) config('laracheck.migrations.enabled', true) && $this->recorder->enabled();
    }

    public function commandStarting(CommandStarting $event): void
    {
        if (! $this->enabled() || ! str_starts_with((string) $event->command, 'migrate') || $event->command === 'migrate:status') {
            return;
        }

        $has = fn (string $option) => $event->input?->hasParameterOption($option, true) ?? false;
        $this->command = ['name' => $event->command, 'forced' => $has('--force'), 'pretend' => $has('--pretend')];
    }

    public function commandFinished(CommandFinished $event): void
    {
        if ($this->run !== null) {
            if ($event->exitCode === 0 || $this->run['error'] !== null) {
                $this->finish($event->exitCode === 0 ? 'success' : 'failed');
            } else {
                // Laravel < 13 has no MigrationFailed event: the exception is reported only after this
                // event, by the console kernel. Keep the run until then (or until the process ends).
                $this->run['status'] = 'failed';
                $this->run['awaiting_error'] = true;
            }
        }
        if (str_starts_with((string) $event->command, 'migrate')) {
            $this->command = null;
        }
    }

    public function migrationsStarted(MigrationsStarted $event): void
    {
        if (! $this->enabled()) {
            return;
        }
        if ($this->run !== null) {
            $this->finish('success'); // migrate:refresh: the "down" half ended without its own event (a failed run stays failed)
        }

        $options = property_exists($event, 'options') ? (array) $event->options : [];
        $this->run = [
            'id' => (string) Str::uuid(),
            'command' => $this->command['name'] ?? null,
            'method' => (string) $event->method,
            'pretend' => (bool) ($options['pretend'] ?? $this->command['pretend'] ?? false),
            'forced' => (bool) ($this->command['forced'] ?? false),
            'started' => microtime(true),
            'steps' => [],
            'status' => null,
            'error' => null,
            'awaiting_error' => false,
        ];
        $this->step = null;
    }

    public function noPendingMigrations(NoPendingMigrations $event): void
    {
        if (! $this->enabled()) {
            return;
        }

        $this->migrationsStarted(new MigrationsStarted($event->method));
        $this->finish('nothing');
    }

    public function migrationStarted(MigrationStarted $event): void
    {
        if ($this->run === null) {
            return;
        }

        $this->run['steps'][] = [
            'migration' => self::name($event),
            'method' => (string) $event->method,
            'status' => 'running',
            'started' => microtime(true),
            'duration_ms' => null,
            'queries' => 0,
            'query_ms' => 0.0,
            'statements' => [],
            'error' => null,
        ];
        $this->step = array_key_last($this->run['steps']);
    }

    public function queryExecuted(QueryExecuted $event): void
    {
        if ($this->step === null || $this->run === null) {
            return;
        }

        $step = &$this->run['steps'][$this->step];
        $step['queries']++;
        $step['query_ms'] += (float) $event->time;
        if (count($step['statements']) < self::MAX_STATEMENTS) {
            $step['statements'][] = mb_substr(SqlNormalizer::normalize($event->sql), 0, 1000);
        }
    }

    public function migrationEnded(MigrationEnded $event): void
    {
        if ($this->step === null || $this->run === null) {
            return;
        }

        $step = &$this->run['steps'][$this->step];
        $step['status'] = 'done';
        $step['duration_ms'] = property_exists($event, 'duration') && $event->duration !== null
            ? (float) $event->duration
            : round((microtime(true) - $step['started']) * 1000, 2);
        $this->step = null;
    }

    public function migrationFailed(object $event): void
    {
        $this->failed($event->exception ?? null);
    }

    public function migrationSkipped(object $event): void
    {
        if ($this->run !== null && is_string($event->migrationName ?? null)) {
            $this->run['steps'][] = ['migration' => $event->migrationName, 'method' => $this->run['method'], 'status' => 'skipped',
                'started' => microtime(true), 'duration_ms' => null, 'queries' => 0, 'query_ms' => 0.0, 'statements' => [], 'error' => null];
        }
    }

    /**
     * An exception reported by the app. Only taken as the run's error on Laravel < 13, after the migrate
     * command already ended with a failure: a migration may report an exception and carry on.
     */
    public function exception(?Throwable $e): void
    {
        if ($this->run === null || ! $this->run['awaiting_error']) {
            return;
        }

        $this->failed($e);
        $this->finish('failed');
    }

    /** The exception that stopped the run. */
    private function failed(?Throwable $e): void
    {
        if ($this->run === null || $e === null || $this->run['error'] !== null) {
            return;
        }

        $message = $e::class.': '.mb_substr($e->getMessage(), 0, 2000);
        if ($this->step !== null) {
            $step = &$this->run['steps'][$this->step];
            $step['status'] = 'failed';
            $step['duration_ms'] = round((microtime(true) - $step['started']) * 1000, 2);
            $step['error'] = $message;
            $this->step = null;
        }
        $this->run['status'] = 'failed';
        $this->run['error'] = $message;
    }

    public function migrationsEnded(MigrationsEnded $event): void
    {
        if ($this->run !== null) {
            $this->finish('success');
        }
    }

    /** The process ends while a run is still open: killed, timed out, or an error nobody reported. */
    public function terminating(): void
    {
        if ($this->run !== null) {
            $this->finish('interrupted');
        }
    }

    private function finish(string $status): void
    {
        $run = $this->run;
        $this->run = null;
        $this->step = null;

        try {
            if ($run['status'] === 'failed') {
                $status = 'failed';
            }
            foreach ($run['steps'] as &$step) {
                if ($step['status'] === 'running') {
                    $step['status'] = $status === 'success' ? 'done' : 'failed';
                    $step['duration_ms'] = round((microtime(true) - $step['started']) * 1000, 2);
                }
                if ($step['status'] === 'failed' && $step['error'] === null) {
                    $step['error'] = $run['error'];
                }
            }
            unset($step);

            $failed = collect($run['steps'])->firstWhere('status', 'failed');

            $this->recorder->record([
                'type' => 'migration_run',
                'id' => $run['id'],
                'command' => $run['command'],
                'method' => $run['method'],
                'status' => $status,
                'pretend' => $run['pretend'],
                'forced' => $run['forced'],
                'failed_migration' => $failed['migration'] ?? null,
                'error' => $run['error'],
                'duration_ms' => round((microtime(true) - $run['started']) * 1000, 2),
                'user' => self::user(),
                'started_at' => $run['started'],
                'steps' => array_map(fn ($s) => array_diff_key($s, ['started' => 0]) + ['timestamp' => $s['started']], $run['steps']),
                'timestamp' => microtime(true),
            ], always: true);
            $this->recorder->flush();
        } catch (Throwable) {
            // never let monitoring break a deploy
        }
    }

    /** "2026_01_01_000000_create_orders_table", also for anonymous migration classes on older Laravel. */
    private static function name(object $event): string
    {
        if (is_string($event->name ?? null) && $event->name !== '') {
            return basename($event->name, '.php');
        }

        try {
            $file = (new \ReflectionObject($event->migration))->getFileName();

            return $file ? basename($file, '.php') : $event->migration::class;
        } catch (Throwable) {
            return $event->migration::class;
        }
    }

    private static function user(): ?string
    {
        if (function_exists('posix_geteuid') && function_exists('posix_getpwuid')) {
            $user = posix_getpwuid(posix_geteuid());
            if (is_array($user) && ! empty($user['name'])) {
                return mb_substr($user['name'], 0, 64);
            }
        }

        $user = getenv('USER') ?: getenv('USERNAME');

        return $user ? mb_substr($user, 0, 64) : null;
    }
}
