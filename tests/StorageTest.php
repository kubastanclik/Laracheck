<?php

namespace Phpguard\Laracheck\Tests;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Phpguard\Laracheck\Facades\Laracheck;
use Phpguard\Laracheck\Models\Issue;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Tests\Support\Payloads;

class StorageTest extends TestCase
{
    public function test_exception_events_keep_milliseconds(): void
    {
        $at = now()->subMinute()->startOfSecond()->addMilliseconds(852);
        $this->store([Payloads::exception(['timestamp' => (float) $at->format('U.u')])]);

        $this->assertSame($at->format('Y-m-d H:i:s.v'), \Phpguard\Laracheck\Models\IssueEvent::sole()->occurred_at->format('Y-m-d H:i:s.v'));
    }

    public function test_a_request_to_the_app_is_stored_in_the_app_database(): void
    {
        Route::get('/users/{id}', function () {
            Schema::hasTable('laracheck_issues'); // any query

            return 'ok';
        });

        $this->get('/users/5')->assertOk();
        $this->app->terminate();

        $request = Db::table('request_events')->first();
        $this->assertSame('users/{id}', $request->route);
        $this->assertSame(200, (int) $request->status_code);
        $this->assertSame(1, Db::table('query_events')->where('trace_id', $request->trace_id)->count());
    }

    public function test_storing_does_not_record_its_own_inserts(): void
    {
        Route::get('/ping', fn () => 'pong');

        $this->get('/ping');
        $this->app->terminate();
        $this->get('/ping');
        $this->app->terminate();

        $this->assertSame(2, Db::table('request_events')->count());
        $this->assertSame(0, Db::table('query_events')->count());
    }

    public function test_a_missing_table_never_breaks_the_application(): void
    {
        Schema::drop('laracheck_request_events');
        Route::get('/ping', fn () => 'pong');

        $this->get('/ping')->assertOk();
        $this->app->terminate();
        Laracheck::captureException(new \RuntimeException('still fine'));
        Laracheck::flush();

        $this->assertSame(1, Issue::count());
    }

    public function test_stores_request_events_with_batch_metadata(): void
    {
        $this->store([Payloads::request(['route' => 'orders/{order}', 'status' => 500, 'duration_ms' => 812.25])]);

        $row = Db::table('request_events')->first();
        $this->assertSame('orders/{order}', $row->route);
        $this->assertSame(500, (int) $row->status_code);
        $this->assertEqualsWithDelta(812.25, (float) $row->duration_ms, 0.001);
        $this->assertSame('production', $row->environment);
    }

    public function test_event_times_follow_the_app_timezone(): void
    {
        config(['app.timezone' => 'Europe/Warsaw']);
        date_default_timezone_set('Europe/Warsaw');
        $this->travelTo(now()->setDate(2026, 7, 1)->setTime(12, 0));

        try {
            $this->store([Payloads::request()]);
        } finally {
            date_default_timezone_set('UTC');
        }

        $this->assertStringStartsWith('2026-07-01 12:00:00', (string) Db::table('request_events')->value('occurred_at'));
    }

    public function test_groups_identical_exceptions_into_one_issue(): void
    {
        $this->store([Payloads::exception(), Payloads::exception()]);
        $this->store([Payloads::exception(['exception' => ['message' => 'Order 999 could not be processed']])]);

        $this->assertSame(1, Issue::count());
        $issue = Issue::first();
        $this->assertSame(3, $issue->events_count);
        $this->assertSame('RuntimeException', $issue->exception_class);
        $this->assertSame('unresolved', $issue->status);
        $this->assertSame(3, Db::table('issue_events')->count());
    }

    public function test_exceptions_thrown_from_different_code_become_separate_issues(): void
    {
        $other = Payloads::exception();
        $other['exception']['frames'][0]['file'] = '/var/www/app/Services/PaymentService.php';
        $other['exception']['frames'][0]['function'] = 'charge';

        $this->store([Payloads::exception(), $other]);

        $this->assertSame(2, Issue::count());
    }

    public function test_client_supplied_fingerprint_overrides_grouping(): void
    {
        $a = Payloads::exception(['fingerprint' => ['payments']]);
        $b = Payloads::exception(['exception' => ['class' => 'LogicException'], 'fingerprint' => ['payments']]);

        $this->store([$a, $b]);

        $this->assertSame(1, Issue::count());
    }

    public function test_a_resolved_issue_reopens_when_it_happens_again(): void
    {
        $this->store([Payloads::exception()]);
        $issue = Issue::first();
        $issue->update(['status' => 'resolved', 'resolved_at' => now()]);

        $this->store([Payloads::exception()]);

        $issue->refresh();
        $this->assertSame('unresolved', $issue->status);
        $this->assertNull($issue->resolved_at);
        $this->assertTrue($issue->is_regression);
    }

    public function test_an_ignored_issue_stays_ignored_but_counts_events(): void
    {
        $this->store([Payloads::exception()]);
        Issue::first()->update(['status' => 'ignored']);

        $this->store([Payloads::exception()]);

        $this->assertSame('ignored', Issue::first()->status);
        $this->assertSame(2, Issue::first()->events_count);
    }

    public function test_queries_with_different_in_list_lengths_share_a_hash(): void
    {
        $this->store([
            Payloads::query(['sql' => 'select * from "posts" where "id" in (?, ?, ?)']),
            Payloads::query(['sql' => "select *   from \"posts\"\n where \"id\" in (?)"]),
        ]);

        $this->assertCount(1, Db::table('query_events')->pluck('sql_hash')->unique());
    }

    public function test_stores_every_performance_event_type(): void
    {
        $this->store([
            Payloads::outgoingRequest(),
            Payloads::job(['status' => 'failed', 'exception' => 'Timeout']),
            Payloads::scheduledTask(['status' => 'failed', 'exit_code' => 1]),
            Payloads::notification(),
        ]);

        $this->assertTrue(Db::table('outgoing_request_events')->where(['host' => 'api.stripe.com', 'status_code' => 200])->exists());
        $this->assertTrue(Db::table('job_events')->where(['job' => 'App\\Jobs\\SendInvoice', 'status' => 'failed', 'exception' => 'Timeout'])->exists());
        $this->assertTrue(Db::table('scheduled_task_events')->where(['task' => 'php artisan reports:daily', 'status' => 'failed', 'exit_code' => 1])->exists());
        $this->assertTrue(Db::table('notification_events')->where(['kind' => 'mail', 'name' => 'App\\Mail\\InvoiceMail'])->exists());
    }

    public function test_invalid_and_unknown_events_are_skipped_without_failing_the_batch(): void
    {
        $this->store([
            ['type' => 'telemetry-from-the-future'],
            ['type' => 'request'],
            'not-an-object',
            Payloads::request(),
        ]);

        $this->assertSame(1, Db::table('request_events')->count());
    }

    public function test_tables_can_live_on_a_separate_connection(): void
    {
        config(['database.connections.monitoring' => config('database.connections.'.config('database.default'))]);
        config(['laracheck.connection' => 'monitoring']);

        $this->assertSame('monitoring', Db::connection()->getName());
        $this->assertSame('monitoring', (new Issue)->getConnectionName());
    }
}
