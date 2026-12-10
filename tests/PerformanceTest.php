<?php

namespace Phpguard\Laracheck\Tests;

use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Phpguard\Laracheck\Facades\Laracheck;
use Phpguard\Laracheck\Storage\InMemoryStorage;
use RuntimeException;

class PerformanceTest extends TestCase
{
    private InMemoryStorage $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->storage = Laracheck::fake();
    }

    public function test_requests_are_recorded_with_route_template_and_counters(): void
    {
        Route::get('/users/{id}', function () {
            DB::select('select 1 where 1 = ?', [1]);
            DB::select('select 2');
            Cache::get('missing');
            Cache::put('k', 'v');
            Cache::get('k');

            return 'ok';
        });

        $this->get('/users/12')->assertOk();

        $request = $this->storage->events('request')[0];
        $this->assertSame('GET', $request['method']);
        $this->assertSame('users/{id}', $request['route']);
        $this->assertSame(200, $request['status']);
        $this->assertSame(2, $request['query_count']);
        $this->assertSame(1, $request['cache_hits']);
        $this->assertSame(1, $request['cache_misses']);
        $this->assertGreaterThan(0, $request['duration_ms']);

        $queries = $this->storage->events('query');
        $this->assertCount(2, $queries);
        $this->assertSame('select 1 where 1 = ?', $queries[0]['sql']);
        $this->assertStringStartsWith('PerformanceTest.php:', $queries[0]['location']);
        $this->assertSame($request['trace_id'], $queries[0]['trace_id']);
    }

    public function test_ignored_paths_are_not_recorded(): void
    {
        config(['laracheck.ignore_paths' => ['up', 'horizon*']]);
        Route::get('/horizon/api/stats', fn () => 'ok');

        $this->get('/horizon/api/stats');

        $this->assertSame([], $this->storage->events('request'));
    }

    public function test_the_dashboard_and_its_queries_are_never_recorded(): void
    {
        config(['laracheck.ignore_paths' => [], 'laracheck.path' => 'monitor']);
        Route::get('/monitor/fake', function () {
            DB::select('select 1');

            return 'ok';
        });

        $this->get('/monitor/fake');
        Laracheck::flush();

        $this->assertSame([], $this->storage->events());
    }

    public function test_queries_outside_a_request_job_or_scheduled_task_are_not_recorded(): void
    {
        // e.g. php artisan migrate, tinker, the database queue worker polling for jobs
        DB::select('select 1');
        Http::fake();
        Http::get('https://example.com');
        Laracheck::captureException(new RuntimeException('but errors are'));
        Laracheck::flush();

        $this->assertSame(['exception'], array_column($this->storage->events(), 'type'));
    }

    public function test_sampling_drops_performance_data_but_keeps_exceptions(): void
    {
        config(['laracheck.sample_rate' => 0.0]);
        Laracheck::startTrace();
        Route::get('/boom', function () {
            DB::select('select 1');
            throw new RuntimeException('boom');
        });

        $this->get('/boom');

        $this->assertSame([], $this->storage->events('request'));
        $this->assertSame([], $this->storage->events('query'));
        $this->assertCount(1, $this->storage->events('exception'));
    }

    public function test_outgoing_http_calls_are_recorded(): void
    {
        Http::fake(['api.stripe.com/*' => Http::response(['ok' => true], 201)]);
        Route::get('/pay', fn () => Http::post('https://api.stripe.com/v1/charges', ['amount' => 100])->status());

        $this->get('/pay');

        $call = $this->storage->events('outgoing_request')[0];
        $this->assertSame('POST', $call['method']);
        $this->assertSame('https://api.stripe.com/v1/charges', $call['url']);
        $this->assertSame(201, $call['status']);
        $this->assertFalse($call['failed']);
    }

    public function test_queue_worker_jobs_get_their_own_trace_and_are_flushed_per_job(): void
    {
        $job = new WorkerJob($this->app, SendInvoice::class, 'emails');

        event(new JobProcessing('redis', $job));
        DB::select('select 1');
        event(new JobProcessed('redis', $job));

        $this->assertCount(1, $this->storage->batches, 'flushed right after the job');
        $recorded = $this->storage->events('job')[0];
        $this->assertSame(SendInvoice::class, $recorded['job']);
        $this->assertSame('processed', $recorded['status']);
        $this->assertSame('emails', $recorded['queue']);
        $this->assertSame($recorded['trace_id'], $this->storage->events('query')[0]['trace_id']);

        event(new JobProcessing('redis', $job));
        event(new JobFailed('redis', $job, new RuntimeException('SMTP down')));

        $failed = $this->storage->events('job')[1];
        $this->assertSame('failed', $failed['status']);
        $this->assertSame('RuntimeException: SMTP down', $failed['exception']);
        $this->assertNotSame($recorded['trace_id'], $failed['trace_id']);
    }

    public function test_jobs_on_the_sync_queue_stay_in_the_current_trace(): void
    {
        Route::get('/dispatch', function () {
            SendInvoice::dispatchSync();

            return 'ok';
        });

        $this->get('/dispatch');

        $job = $this->storage->events('job')[0];
        $request = $this->storage->events('request')[0];
        $this->assertSame($request['trace_id'], $job['trace_id']);
        $this->assertCount(1, $this->storage->batches);
    }

    public function test_scheduled_tasks_are_recorded(): void
    {
        $task = $this->app->make(Schedule::class)->command('inspire')->dailyAt('06:00');
        $task->exitCode = 1;

        event(new ScheduledTaskStarting($task));
        event(new ScheduledTaskFinished($task, 1.5));

        $recorded = $this->storage->events('scheduled_task')[0];
        $this->assertSame('php artisan inspire', $recorded['task']);
        $this->assertSame('0 6 * * *', $recorded['expression']);
        $this->assertSame('failed', $recorded['status']);
        $this->assertSame(1, $recorded['exit_code']);
        $this->assertEqualsWithDelta(1500, $recorded['duration_ms'], 0.1);
    }

    public function test_laracheck_own_scheduled_commands_are_not_recorded(): void
    {
        $task = $this->app->make(Schedule::class)->command('laracheck:alerts')->everyMinute();

        event(new ScheduledTaskStarting($task));
        DB::select('select 1');
        event(new ScheduledTaskFinished($task, 0.1));

        $this->assertSame([], $this->storage->events());
    }

    public function test_mail_and_notifications_are_recorded_once_each(): void
    {
        Route::get('/welcome', function () {
            Mail::raw('Hello', fn ($m) => $m->to('a@example.com')->subject('Welcome aboard'));
            Notification::route('mail', 'b@example.com')->notify(new OrderShipped);

            return 'ok';
        });

        $this->get('/welcome');

        $events = $this->storage->events('notification');
        $this->assertCount(2, $events);
        $this->assertSame(['kind' => 'mail', 'name' => 'Welcome aboard', 'channel' => 'mail', 'failed' => false],
            array_intersect_key($events[0], array_flip(['kind', 'name', 'channel', 'failed'])));
        $this->assertSame(['kind' => 'notification', 'name' => OrderShipped::class, 'channel' => 'mail'],
            array_intersect_key($events[1], array_flip(['kind', 'name', 'channel'])));
    }

    public function test_queries_become_breadcrumbs_of_a_later_exception(): void
    {
        DB::select('select 42');
        Laracheck::captureException(new RuntimeException('after query'));
        Laracheck::flush();

        $crumbs = $this->storage->events('exception')[0]['breadcrumbs'];
        $this->assertSame('select 42', collect($crumbs)->where('type', 'query')->last()['message']);
    }
}
