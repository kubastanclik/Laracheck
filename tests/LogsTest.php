<?php

namespace Phpguard\Laracheck\Tests;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Phpguard\Laracheck\Mail\AlertMail;
use Phpguard\Laracheck\Models\AlertRule;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Tests\Support\Payloads;

class LogsTest extends TestCase
{
    public function test_logs_written_during_a_request_are_stored_with_its_trace(): void
    {
        Route::get('/checkout', function () {
            Log::warning('Payment retry for order {order}', ['order' => 77, 'password' => 'hunter2', 'card' => ['number' => '4242']]);
            Log::debug('noise');

            return 'ok';
        });

        $this->get('/checkout')->assertOk();

        $log = Db::table('logs')->sole();
        $this->assertSame('warning', $log->level);
        $this->assertSame('Payment retry for order {order}', $log->message);
        $context = json_decode($log->context, true);
        $this->assertSame(77, $context['order']);
        $this->assertSame('[redacted]', $context['password']);
        $this->assertSame(Db::table('request_events')->value('trace_id'), $log->trace_id);
    }

    public function test_errors_logged_outside_requests_are_kept_too(): void
    {
        Artisan::command('import:products', fn () => Log::error('Import failed: feed returned 503', ['exception' => new \RuntimeException('HTTP 503')]));

        $this->artisan('import:products');
        app(\Phpguard\Laracheck\Recorder::class)->flush();

        $log = Db::table('logs')->sole();
        $this->assertSame('error', $log->level);
        $this->assertStringContainsString('RuntimeException: HTTP 503', $log->context);
    }

    public function test_the_minimum_level_is_configurable(): void
    {
        config(['laracheck.logs.level' => 'error']);
        Route::get('/x', function () {
            Log::warning('skip me');
            Log::critical('keep me');

            return 'ok';
        });

        $this->get('/x');

        $this->assertSame(['keep me'], Db::table('logs')->pluck('message')->all());
    }

    public function test_logs_page_filters_by_level_and_text_and_the_trace_shows_them(): void
    {
        $trace = (string) \Illuminate\Support\Str::uuid();
        $this->store([
            Payloads::request(['trace_id' => $trace]),
            ['type' => 'log', 'trace_id' => $trace, 'level' => 'error', 'message' => 'Stripe webhook signature mismatch', 'timestamp' => microtime(true)],
            ['type' => 'log', 'trace_id' => $trace, 'level' => 'info', 'message' => 'User logged in', 'timestamp' => microtime(true)],
        ]);
        $admin = $this->admin();

        $this->actingAs($admin)->get('/laracheck/logs')->assertOk()->assertSee('Stripe webhook signature mismatch')->assertSee('User logged in');
        $this->actingAs($admin)->get('/laracheck/logs?level=error')->assertOk()->assertSee('Stripe webhook')->assertDontSee('User logged in');
        $this->actingAs($admin)->get('/laracheck/logs?q=stripe')->assertOk()->assertDontSee('User logged in');
        $this->actingAs($admin)->get('/laracheck/traces/'.$trace)->assertOk()->assertSee('Stripe webhook signature mismatch');
    }

    public function test_log_count_alert(): void
    {
        Mail::fake();
        AlertRule::create(['name' => 'stripe', 'type' => 'log_count', 'threshold' => 2, 'filters' => ['level' => 'error', 'message' => 'stripe'],
            'channels' => [['type' => 'email', 'target' => 'ops@example.com']]]);

        $this->store([
            ['type' => 'log', 'level' => 'error', 'message' => 'Stripe timeout', 'timestamp' => microtime(true)],
            ['type' => 'log', 'level' => 'warning', 'message' => 'Stripe slow', 'timestamp' => microtime(true)],
            ['type' => 'log', 'level' => 'critical', 'message' => 'Mailgun down', 'timestamp' => microtime(true)],
        ]);
        $this->artisan('laracheck:alerts');
        Mail::assertNothingSent();

        $this->store([['type' => 'log', 'level' => 'critical', 'message' => 'Stripe refused the key', 'timestamp' => microtime(true)]]);
        $this->artisan('laracheck:alerts');
        Mail::assertSent(AlertMail::class, 1);
    }
}
