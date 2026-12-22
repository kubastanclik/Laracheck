<?php

namespace Phpguard\Laracheck\Storage;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Phpguard\Laracheck\Releases\Deploys;
use Phpguard\Laracheck\Support\Db;
use Throwable;

/**
 * Writes one batch of recorded events into the laracheck_* tables. Invalid events are dropped:
 * one bad event must never cost the rest, and storage problems must never reach the application.
 */
class DatabaseStorage implements Storage
{
    private const TABLES = [
        'request' => 'request_events',
        'query' => 'query_events',
        'outgoing_request' => 'outgoing_request_events',
        'job' => 'job_events',
        'scheduled_task' => 'scheduled_task_events',
        'notification' => 'notification_events',
        'log' => 'logs',
        'security' => 'security_events',
        'broadcast' => 'broadcasts',
    ];

    public function __construct(private IssueRecorder $issues) {}

    public function store(array $batch): void
    {
        $meta = [
            'environment' => self::str($batch['environment'] ?? null, 64),
            'release' => self::str($batch['release'] ?? null, 128),
            'server' => self::str($batch['server'] ?? null, 128),
        ];

        $rows = array_fill_keys(array_keys(self::TABLES), []);

        // a migrate run (and whatever it flushes with it, such as deprecation warnings) is part of deploying,
        // not traffic of the new release: it does not mark a deploy
        $migrating = in_array('migration_run', array_column(array_filter((array) ($batch['events'] ?? []), 'is_array'), 'type'), true);
        if ($meta['release'] !== null && ! $migrating && ($first = $batch['events'][0] ?? null) && is_array($first)) {
            $this->attempt(fn () => Deploys::seen($meta['release'], $meta['environment'], self::time($first)));
        }

        foreach ($batch['events'] ?? [] as $event) {
            if (! is_array($event) || ! is_string($event['type'] ?? null)) {
                continue;
            }

            if ($event['type'] === 'exception') {
                if (is_array($event['exception'] ?? null) && isset($event['exception']['class'])) {
                    $this->attempt(fn () => $this->issues->record($event, $meta));

                    // a server exception inside a browser session is one of that session's errors too
                    if (($event['platform'] ?? 'php') === 'php' && ($session = self::uuid($event['session_id'] ?? null))) {
                        $this->attempt(fn () => Db::table('browser_sessions')->where('id', $session)->increment('errors_count'));
                    }
                }

                continue;
            }

            if ($event['type'] === 'migration_run') {
                $this->attempt(fn () => $this->storeMigrationRun($event, $meta));

                continue;
            }

            if (! isset(self::TABLES[$event['type']])) {
                continue;
            }

            $row = $this->{Str::camel('row_'.$event['type'])}($event, $meta);

            if ($row !== null) {
                $rows[$event['type']][] = ['trace_id' => self::traceId($event)] + $row;
            }
        }

        foreach ($rows as $type => $typeRows) {
            if ($typeRows !== []) {
                // Each table on its own: a missing/broken table must not take the others down.
                $this->attempt(fn () => Db::connection()->transaction(function () use ($type, $typeRows) {
                    foreach (array_chunk($typeRows, 200) as $chunk) {
                        Db::table(self::TABLES[$type])->insert($chunk);
                    }
                }));
            }
        }

        $this->attempt(fn () => $this->identifySessions($rows['request']));
    }

    /** A browser session learns who its user is from the server requests made in it. */
    private function identifySessions(array $requests): void
    {
        $users = [];
        foreach ($requests as $row) {
            if ($row['session_id'] !== null && $row['user_id'] !== null) {
                $users[$row['session_id']] = $row['user_id'];
            }
        }

        foreach ($users as $session => $user) {
            Db::table('browser_sessions')->where('id', $session)
                ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $user))
                ->update(['user_id' => $user]);
        }
    }

    /** Last storage failure in this process (e.g. tables not created yet); shown by laracheck:test. */
    public static ?Throwable $lastError = null;

    private function attempt(callable $write): void
    {
        try {
            $write();
        } catch (Throwable $e) {
            self::$lastError = $e;
        }
    }

    private function rowRequest(array $e, array $meta): ?array
    {
        if (! isset($e['method'], $e['url'], $e['status'], $e['duration_ms'])) {
            return null;
        }

        return [
            'method' => self::str($e['method'], 10),
            'route' => self::str($e['route'] ?? null, 255),
            'url' => self::str($e['url'], 2048),
            'status_code' => (int) $e['status'],
            'duration_ms' => (float) $e['duration_ms'],
            'memory_peak' => isset($e['memory_peak']) ? (int) $e['memory_peak'] : null,
            'user_id' => self::str($e['user_id'] ?? null, 255),
            'ip' => self::str($e['ip'] ?? null, 45),
            'query_count' => (int) ($e['query_count'] ?? 0),
            'query_ms' => (float) ($e['query_ms'] ?? 0),
            'cache_hits' => (int) ($e['cache_hits'] ?? 0),
            'cache_misses' => (int) ($e['cache_misses'] ?? 0),
            'environment' => $meta['environment'],
            'server' => $meta['server'],
            'session_id' => self::uuid($e['session_id'] ?? null),
            'occurred_at' => self::time($e),
        ];
    }

    private function rowQuery(array $e, array $meta): ?array
    {
        if (! is_string($e['sql'] ?? null) || ! isset($e['duration_ms'])) {
            return null;
        }

        return [
            'sql_hash' => SqlNormalizer::hash($e['sql']),
            'statement' => self::str(SqlNormalizer::normalize($e['sql']), 10000),
            'connection' => self::str($e['connection'] ?? null, 255),
            'duration_ms' => (float) $e['duration_ms'],
            'location' => self::str($e['location'] ?? null, 255),
            'occurred_at' => self::time($e),
        ];
    }

    private function rowOutgoingRequest(array $e, array $meta): ?array
    {
        if (! is_string($e['url'] ?? null) || ! isset($e['duration_ms'])) {
            return null;
        }

        return [
            'method' => self::str($e['method'] ?? 'GET', 10),
            'host' => self::str(parse_url($e['url'], PHP_URL_HOST) ?: 'unknown', 255),
            'url' => self::str($e['url'], 2048),
            'status_code' => isset($e['status']) ? (int) $e['status'] : null,
            'duration_ms' => (float) $e['duration_ms'],
            'failed' => (bool) ($e['failed'] ?? false),
            'occurred_at' => self::time($e),
        ];
    }

    private function rowJob(array $e, array $meta): ?array
    {
        if (! is_string($e['job'] ?? null) || ! in_array($e['status'] ?? null, ['processed', 'failed', 'released'], true)) {
            return null;
        }

        return [
            'job' => self::str($e['job'], 255),
            'queue' => self::str($e['queue'] ?? null, 255),
            'connection' => self::str($e['connection'] ?? null, 255),
            'status' => $e['status'],
            'attempt' => (int) ($e['attempt'] ?? 1),
            'duration_ms' => (float) ($e['duration_ms'] ?? 0),
            'exception' => self::str($e['exception'] ?? null, 5000),
            'environment' => $meta['environment'],
            'occurred_at' => self::time($e),
        ];
    }

    private function rowScheduledTask(array $e, array $meta): ?array
    {
        if (! is_string($e['task'] ?? null) || ! in_array($e['status'] ?? null, ['finished', 'failed', 'skipped', 'missed'], true)) {
            return null;
        }

        return [
            'task' => self::str($e['task'], 255),
            'expression' => self::str($e['expression'] ?? null, 255),
            'status' => $e['status'],
            'exit_code' => isset($e['exit_code']) ? (int) $e['exit_code'] : null,
            'duration_ms' => (float) ($e['duration_ms'] ?? 0),
            'environment' => $meta['environment'],
            'occurred_at' => self::time($e),
        ];
    }

    private function rowNotification(array $e, array $meta): ?array
    {
        if (! is_string($e['name'] ?? null) || ! in_array($e['kind'] ?? null, ['mail', 'notification'], true)) {
            return null;
        }

        return [
            'kind' => $e['kind'],
            'name' => self::str($e['name'], 255),
            'channel' => self::str($e['channel'] ?? null, 255),
            'failed' => (bool) ($e['failed'] ?? false),
            'occurred_at' => self::time($e),
        ];
    }

    private function rowLog(array $e, array $meta): ?array
    {
        if (! is_string($e['message'] ?? null) || ! in_array($e['level'] ?? null, \Phpguard\Laracheck\Recorder::LOG_LEVELS, true)) {
            return null;
        }

        return [
            'session_id' => self::uuid($e['session_id'] ?? null),
            'level' => $e['level'],
            'message' => self::str($e['message'], 4000),
            'context' => self::str($e['context'] ?? null, 8000),
            'occurred_at' => self::time($e),
        ];
    }

    /** A migrate run with its migrations (see Migrations\MigrationMonitor). */
    private function storeMigrationRun(array $e, array $meta): void
    {
        $id = self::uuid($e['id'] ?? null);
        if ($id === null || ! in_array($e['method'] ?? null, ['up', 'down'], true)
            || ! in_array($e['status'] ?? null, ['success', 'failed', 'nothing', 'interrupted'], true)) {
            return;
        }

        $steps = [];
        foreach (array_slice(array_filter((array) ($e['steps'] ?? []), 'is_array'), 0, 1000) as $step) {
            if (! is_string($step['migration'] ?? null) || ! in_array($step['status'] ?? null, ['done', 'failed', 'skipped'], true)) {
                continue;
            }
            $statements = array_values(array_filter((array) ($step['statements'] ?? []), 'is_string'));
            $steps[] = [
                'run_id' => $id,
                'migration' => self::str($step['migration'], 255),
                'method' => self::str($step['method'] ?? $e['method'], 8),
                'status' => $step['status'],
                'duration_ms' => isset($step['duration_ms']) ? (float) $step['duration_ms'] : null,
                'queries' => max(0, (int) ($step['queries'] ?? 0)),
                'query_ms' => (float) ($step['query_ms'] ?? 0),
                'statements' => $statements ? self::str(json_encode($statements, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR), 30000) : null,
                'error' => self::str($step['error'] ?? null, 4000),
                'occurred_at' => self::time($step),
            ];
        }

        Db::connection()->transaction(function () use ($e, $meta, $id, $steps) {
            Db::table('migration_runs')->insert([
                'id' => $id,
                'trace_id' => self::traceId($e),
                'command' => self::str($e['command'] ?? null, 64),
                'method' => $e['method'],
                'status' => $e['status'],
                'pretend' => (bool) ($e['pretend'] ?? false),
                'forced' => (bool) ($e['forced'] ?? false),
                'migrations_count' => count(array_filter($steps, fn ($s) => $s['status'] !== 'skipped')),
                'failed_migration' => self::str($e['failed_migration'] ?? null, 255),
                'error' => self::str($e['error'] ?? null, 4000),
                'duration_ms' => (float) ($e['duration_ms'] ?? 0),
                'environment' => $meta['environment'],
                'release' => $meta['release'],
                'server' => $meta['server'],
                'user' => self::str($e['user'] ?? null, 64),
                'started_at' => self::time(['timestamp' => $e['started_at'] ?? null]),
                'occurred_at' => self::time($e),
            ]);
            foreach (array_chunk($steps, 200) as $chunk) {
                Db::table('migration_steps')->insert($chunk);
            }
        });
    }

    private function rowBroadcast(array $e, array $meta): ?array
    {
        if (! is_string($e['event'] ?? null) || $e['event'] === '') {
            return null;
        }
        $channels = array_values(array_filter(array_map(fn ($c) => is_scalar($c) ? (string) $c : null, (array) ($e['channels'] ?? []))));

        return [
            'event' => self::str($e['event'], 255),
            'connection' => self::str($e['connection'] ?? null, 64),
            'channels' => self::str(implode(',', $channels), 2048),
            'channels_count' => min(65535, count($channels)),
            'payload_bytes' => isset($e['payload_bytes']) ? max(0, (int) $e['payload_bytes']) : null,
            'duration_ms' => (float) ($e['duration_ms'] ?? 0),
            'failed' => (bool) ($e['failed'] ?? false),
            'error' => self::str($e['error'] ?? null, 2000),
            'environment' => $meta['environment'],
            'occurred_at' => self::time($e),
        ];
    }

    private function rowSecurity(array $e, array $meta): ?array
    {
        if (! in_array($e['kind'] ?? null, ['request', 'login_failed', 'lockout', 'login', 'registered', 'reset_requested', 'otp_failed'], true)) {
            return null;
        }

        return [
            'kind' => $e['kind'],
            'signature' => self::str($e['signature'] ?? null, 32),
            'ip' => self::str($e['ip'] ?? null, 45),
            'user_id' => self::str($e['user_id'] ?? null, 255),
            'identifier' => self::str($e['identifier'] ?? null, 255),
            'method' => self::str($e['method'] ?? null, 10),
            'url' => self::str($e['url'] ?? null, 2048),
            'route' => self::str($e['route'] ?? null, 255),
            'status_code' => isset($e['status']) ? (int) $e['status'] : null,
            'user_agent' => self::str($e['user_agent'] ?? null, 512),
            'environment' => $meta['environment'],
            'occurred_at' => self::time($e),
        ];
    }

    public static function uuid(mixed $id): ?string
    {
        return is_string($id) && Str::isUuid($id) ? strtolower($id) : null;
    }

    public static function traceId(array $e): string
    {
        $id = $e['trace_id'] ?? null;

        return is_string($id) && Str::isUuid($id) ? strtolower($id) : (string) Str::uuid();
    }

    /** Event time as a wall-clock string in the app timezone (the way Laravel stores its own timestamps). */
    public static function time(array $e): string
    {
        $now = CarbonImmutable::now();
        $ts = $e['timestamp'] ?? null;
        $time = is_numeric($ts) ? CarbonImmutable::createFromTimestamp((float) $ts, $now->getTimezone()) : $now;

        return ($time->gt($now->addMinutes(5)) ? $now : $time)->format('Y-m-d H:i:s.v');
    }

    public static function str(mixed $value, int $max): ?string
    {
        if ($value === null || is_array($value) || is_object($value)) {
            return null;
        }

        return mb_substr((string) $value, 0, $max);
    }
}
