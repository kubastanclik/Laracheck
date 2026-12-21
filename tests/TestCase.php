<?php

namespace Phpguard\Laracheck\Tests;

use Illuminate\Foundation\Auth\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as Orchestra;
use Phpguard\Laracheck\Facades\Laracheck;
use Phpguard\Laracheck\LaracheckServiceProvider;
use Phpguard\Laracheck\Storage\DatabaseStorage;
use Phpguard\Laracheck\Tests\Support\Payloads;

/**
 * Runs on in-memory SQLite by default. LARACHECK_TEST_DB=mysql|mariadb|pgsql (+ _PORT, _USER, _PASSWORD)
 * runs the same suite against a real server.
 */
abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    protected function getPackageProviders($app): array
    {
        return [LaracheckServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return ['Laracheck' => Laracheck::class];
    }

    protected function defineEnvironment($app): void
    {
        $config = $app['config'];
        $config->set('laracheck.enabled', true);
        $config->set('laracheck.in_app_paths', [__DIR__]);
        $config->set('laracheck.release', 'v2.0.0');
        $config->set('mail.default', 'array');
        $config->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $config->set('database.default', 'testing');

        if (($driver = env('LARACHECK_TEST_DB', 'sqlite')) !== 'sqlite') {
            $config->set('database.connections.testing', [
                'driver' => $driver,
                'host' => '127.0.0.1',
                'port' => env('LARACHECK_TEST_DB_PORT'),
                'database' => 'laracheck',
                'username' => env('LARACHECK_TEST_DB_USER', 'laracheck'),
                'password' => env('LARACHECK_TEST_DB_PASSWORD', 'secret'),
                'charset' => $driver === 'pgsql' ? 'utf8' : 'utf8mb4',
                'collation' => $driver === 'pgsql' ? null : 'utf8mb4_unicode_ci',
                'prefix' => '',
                'search_path' => 'public',
            ]);
        }
    }

    /** Store events the same way the recorder does at the end of a request. */
    protected function store(array $events, array $batch = []): void
    {
        app(DatabaseStorage::class)->store(Payloads::batch($events, $batch));
    }

    /** As on an app where laracheck was just required and nothing was migrated yet. */
    protected function dropLaracheckTables(): void
    {
        foreach (['migration_steps', 'migration_runs', 'websocket_connections', 'broadcasts', 'security_events', 'settings', 'logs', 'web_vitals', 'issue_activities', 'deploys', 'browser_replay_chunks', 'browser_page_views', 'browser_sessions', 'alert_notifications', 'alert_rules',
            'notification_events', 'scheduled_task_events', 'job_events', 'outgoing_request_events', 'query_events',
            'request_events', 'issue_events', 'issues'] as $table) {
            Schema::drop('laracheck_'.$table);
        }
        DB::table('migrations')->where('migration', 'like', '%laracheck%')->delete();
    }

    protected function admin(): User
    {
        config(['laracheck.allowed_emails' => ['admin@example.com']]);

        return (new User)->forceFill(['id' => 1, 'email' => 'admin@example.com', 'name' => 'Admin']);
    }
}
