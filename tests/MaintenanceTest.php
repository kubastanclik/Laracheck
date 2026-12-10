<?php

namespace Phpguard\Laracheck\Tests;

use Illuminate\Support\Facades\Schema;
use Phpguard\Laracheck\Models\Issue;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Support\Period;
use Phpguard\Laracheck\Support\Stats;
use Phpguard\Laracheck\Tests\Support\Payloads;

class MaintenanceTest extends TestCase
{
    public function test_prune_removes_events_older_than_retention_but_keeps_issues(): void
    {
        config(['laracheck.retention_days' => 14]);
        $old = ['timestamp' => now()->subDays(20)->getTimestamp()];

        $this->store([
            Payloads::exception($old), Payloads::exception(),
            Payloads::request($old), Payloads::request(),
            Payloads::query($old), Payloads::outgoingRequest($old), Payloads::job($old),
            Payloads::scheduledTask($old), Payloads::notification($old),
        ]);

        $this->artisan('laracheck:prune')->assertSuccessful();

        $this->assertSame(1, Db::table('issue_events')->count());
        $this->assertSame(1, Db::table('request_events')->count());
        foreach (['query_events', 'outgoing_request_events', 'job_events', 'scheduled_task_events', 'notification_events'] as $table) {
            $this->assertSame(0, Db::table($table)->count(), $table);
        }
        $this->assertSame(1, Issue::count());
    }

    public function test_alerts_and_prune_are_added_to_the_app_scheduler(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('laracheck:alerts')
            ->expectsOutputToContain('laracheck:prune')
            ->assertSuccessful();
    }

    public function test_install_creates_the_tables_and_explains_access(): void
    {
        $this->dropLaracheckTables();

        $this->artisan('laracheck:install')
            ->expectsOutputToContain(url('laracheck'))
            ->expectsOutputToContain('LARACHECK_ALLOWED_EMAILS')
            ->assertSuccessful();

        $this->assertTrue(Schema::hasTable('laracheck_issues'));
        $this->assertTrue(Schema::hasTable('laracheck_request_events'));
    }

    public function test_test_command_stores_a_test_exception(): void
    {
        $this->artisan('laracheck:test')->expectsOutputToContain(url('laracheck/issues'))->assertSuccessful();

        $this->assertStringContainsString('laracheck:test', Issue::first()->message);
    }

    public function test_percentiles_work_on_the_current_database(): void
    {
        $this->store(array_map(fn ($ms) => Payloads::request(['duration_ms' => $ms]), range(1, 100)));

        $p95 = (float) Db::table('request_events')->value(Stats::percentile('duration_ms', 0.95));

        $this->assertEqualsWithDelta(95, $p95, 1.0);
    }

    public function test_chart_buckets_line_up_with_stored_times_in_a_non_utc_timezone(): void
    {
        config(['app.timezone' => 'Europe/Warsaw']);
        date_default_timezone_set('Europe/Warsaw');

        try {
            $this->store([Payloads::request(), Payloads::request()]);
            $period = Period::fromKey('1h');
            $series = Stats::series(Db::table('request_events')->where('occurred_at', '>=', $period->since), $period);
        } finally {
            date_default_timezone_set('UTC');
        }

        $this->assertSame(2.0, end($series)[1], 'both requests land in the current bucket');
    }
}
