<?php

namespace Phpguard\Laracheck\Tests;

use Illuminate\Foundation\Testing\WithConsoleEvents;
use Illuminate\Support\Facades\Artisan;
use Phpguard\Laracheck\Support\Db;

class MigrationsTest extends TestCase
{
    // a real php artisan always sends CommandStarting/CommandFinished; test runs only with this trait
    use WithConsoleEvents;

    private function path(string $dir): array
    {
        return ['--path' => __DIR__.'/fixtures/migrations/'.$dir, '--realpath' => true];
    }

    /** Runs the command and returns the run it recorded (several runs can start in the same millisecond). */
    private function migrateRun(string $command, string $dir, array $options = []): object
    {
        $before = Db::table('migration_runs')->pluck('id')->all();
        try {
            Artisan::call($command, $this->path($dir) + $options);
        } catch (\Illuminate\Database\QueryException $e) {
            // what the console kernel does with it in a real `php artisan migrate` (Laravel < 13 learns the
            // error only here; Laravel 13 already had it from its MigrationFailed event)
            report($e);
            $this->lastException = $e;
        }

        return Db::table('migration_runs')->whereNotIn('id', $before)->sole();
    }

    private ?\Throwable $lastException = null;

    public function test_a_migrate_run_is_recorded_with_each_migration_and_its_sql_without_values(): void
    {
        $run = $this->migrateRun('migrate', 'ok', ['--force' => true]);
        $this->assertSame(['migrate', 'up', 'success', 1, 1], [$run->command, $run->method, $run->status, (int) $run->migrations_count, (int) $run->forced]);

        $step = Db::table('migration_steps')->where('run_id', $run->id)->sole();
        $this->assertSame(['2026_01_01_000000_create_widgets_table', 'done'], [$step->migration, $step->status]);
        $this->assertGreaterThanOrEqual(2, (int) $step->queries);
        $statements = json_decode($step->statements, true);
        // quoting differs per database: "widgets" (SQLite, PostgreSQL), `widgets` (MySQL)
        $this->assertMatchesRegularExpression('/^create table ["`]widgets["`]/', $statements[0]);
        $this->assertMatchesRegularExpression('/^insert into ["`]widgets["`] \\(["`]name["`]\\) values \\(\\?\\)$/', $statements[1]);
        $this->assertStringNotContainsString('secret-widget-name', $step->statements);
        $this->assertNotNull($step->duration_ms);
    }

    public function test_nothing_to_migrate_and_rollbacks_are_recorded_too(): void
    {
        $this->migrateRun('migrate', 'ok');
        $nothing = $this->migrateRun('migrate', 'ok');
        $this->assertSame(['migrate', 'nothing', 0], [$nothing->command, $nothing->status, (int) $nothing->migrations_count]);

        $run = $this->migrateRun('migrate:rollback', 'ok');
        $this->assertSame(['migrate:rollback', 'down', 'success'], [$run->command, $run->method, $run->status]);
        $this->assertSame('down', Db::table('migration_steps')->where('run_id', $run->id)->value('method'));
    }

    public function test_a_failing_migration_is_recorded_with_its_error_and_the_exception_still_stops_the_deploy(): void
    {
        $run = $this->migrateRun('migrate', 'failing');

        $this->assertStringContainsString('gadgets_that_do_not_exist', $this->lastException?->getMessage() ?? 'not thrown');
        $this->assertSame(['failed', '2026_01_02_000000_add_price_to_gadgets_table'], [$run->status, $run->failed_migration]);
        $this->assertStringContainsString('QueryException', (string) $run->error);
        $step = Db::table('migration_steps')->where('run_id', $run->id)->sole();
        $this->assertSame('failed', $step->status);
        $this->assertStringContainsString('gadgets_that_do_not_exist', (string) $step->error);
    }

    public function test_the_page_lists_runs_steps_and_pending_migrations(): void
    {
        $this->migrateRun('migrate', 'ok');
        $this->migrateRun('migrate:rollback', 'ok');
        app('migrator')->path(__DIR__.'/fixtures/migrations/failing');

        $this->actingAs($this->admin())->get('/laracheck/migrations')
            ->assertOk()
            ->assertSee('Beta')
            ->assertSee('2026_01_01_000000_create_widgets_table')
            ->assertSee('migrate:rollback')
            ->assertSee('rollback')
            ->assertSee('1 migration is deployed but has not run', false)
            ->assertSee('2026_01_02_000000_add_price_to_gadgets_table');
    }

    public function test_an_exception_a_migration_reports_and_survives_does_not_fail_the_run(): void
    {
        $monitor = app(\Phpguard\Laracheck\Migrations\MigrationMonitor::class);
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Database\Events\MigrationStarted::class,
            fn () => $monitor->exception(new \RuntimeException('reported and handled inside the migration')));

        $run = $this->migrateRun('migrate', 'ok');

        $this->assertSame(['success', null], [$run->status, $run->error]);
    }

    public function test_it_can_be_switched_off(): void
    {
        config(['laracheck.migrations.enabled' => false]);
        $before = Db::table('migration_runs')->count();

        $this->artisan('migrate', $this->path('ok'))->assertSuccessful();

        $this->assertSame($before, Db::table('migration_runs')->count());
    }

    public function test_migration_history_is_kept_for_a_year(): void
    {
        $old = $this->migrateRun('migrate', 'ok')->id;
        $recent = $this->migrateRun('migrate:rollback', 'ok')->id;
        Db::table('migration_runs')->where('id', $old)->update(['occurred_at' => now()->subDays(400)]);
        Db::table('migration_runs')->where('id', $recent)->update(['occurred_at' => now()->subDays(100)]);

        $this->artisan('laracheck:prune')->assertSuccessful();

        $this->assertFalse(Db::table('migration_runs')->where('id', $old)->exists());
        $this->assertSame(0, Db::table('migration_steps')->where('run_id', $old)->count());
        $this->assertTrue(Db::table('migration_runs')->where('id', $recent)->exists());
    }
}
