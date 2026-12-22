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

    private function lastRun(): object
    {
        return Db::table('migration_runs')->orderByDesc('started_at')->first();
    }

    public function test_a_migrate_run_is_recorded_with_each_migration_and_its_sql_without_values(): void
    {
        $this->artisan('migrate', $this->path('ok') + ['--force' => true])->assertSuccessful();

        $run = $this->lastRun();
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
        $this->artisan('migrate', $this->path('ok'))->assertSuccessful();
        $this->artisan('migrate', $this->path('ok'))->assertSuccessful();
        $this->assertSame(['migrate', 'nothing', 0], [$this->lastRun()->command, $this->lastRun()->status, (int) $this->lastRun()->migrations_count]);

        $this->artisan('migrate:rollback', $this->path('ok'))->assertSuccessful();
        $run = $this->lastRun();
        $this->assertSame(['migrate:rollback', 'down', 'success'], [$run->command, $run->method, $run->status]);
        $this->assertSame('down', Db::table('migration_steps')->where('run_id', $run->id)->value('method'));
    }

    public function test_a_failing_migration_is_recorded_with_its_error_and_the_exception_still_stops_the_deploy(): void
    {
        try {
            Artisan::call('migrate', $this->path('failing'));
            $this->fail('the migration should have thrown');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertStringContainsString('gadgets_that_do_not_exist', $e->getMessage());
        }

        $run = $this->lastRun();
        $this->assertSame(['failed', '2026_01_02_000000_add_price_to_gadgets_table'], [$run->status, $run->failed_migration]);
        $this->assertStringContainsString('QueryException', $run->error);
        $step = Db::table('migration_steps')->where('run_id', $run->id)->sole();
        $this->assertSame('failed', $step->status);
        $this->assertStringContainsString('gadgets_that_do_not_exist', $step->error);
    }

    public function test_the_page_lists_runs_steps_and_pending_migrations(): void
    {
        $this->artisan('migrate', $this->path('ok'))->assertSuccessful();
        $this->artisan('migrate:rollback', $this->path('ok'))->assertSuccessful();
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

    public function test_it_can_be_switched_off(): void
    {
        config(['laracheck.migrations.enabled' => false]);
        $before = Db::table('migration_runs')->count();

        $this->artisan('migrate', $this->path('ok'))->assertSuccessful();

        $this->assertSame($before, Db::table('migration_runs')->count());
    }

    public function test_migration_history_is_kept_for_a_year(): void
    {
        $this->artisan('migrate', $this->path('ok'))->assertSuccessful();
        $old = $this->lastRun()->id;
        Db::table('migration_runs')->where('id', $old)->update(['occurred_at' => now()->subDays(400)]);
        $this->artisan('migrate:rollback', $this->path('ok'))->assertSuccessful();
        $recent = $this->lastRun()->id;
        Db::table('migration_runs')->where('id', $recent)->update(['occurred_at' => now()->subDays(100)]);

        $this->artisan('laracheck:prune')->assertSuccessful();

        $this->assertFalse(Db::table('migration_runs')->where('id', $old)->exists());
        $this->assertSame(0, Db::table('migration_steps')->where('run_id', $old)->count());
        $this->assertTrue(Db::table('migration_runs')->where('id', $recent)->exists());
    }
}
