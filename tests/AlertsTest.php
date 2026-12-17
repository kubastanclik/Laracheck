<?php

namespace Phpguard\Laracheck\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Phpguard\Laracheck\Mail\AlertMail;
use Phpguard\Laracheck\Models\AlertRule;
use Phpguard\Laracheck\Models\Issue;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Tests\Support\Payloads;

class AlertsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::fake();
    }

    private function rule(string $type, array $attributes = []): AlertRule
    {
        return AlertRule::create(array_merge([
            'name' => $type,
            'type' => $type,
            'channels' => [
                ['type' => 'email', 'target' => 'ops@example.com'],
                ['type' => 'slack', 'target' => 'https://hooks.slack.test/abc'],
                ['type' => 'webhook', 'target' => 'https://example.test/hook'],
            ],
        ], $attributes));
    }

    private function ingest(array $events): void
    {
        $this->store($events);
    }

    public function test_new_issue_rule_notifies_every_channel_once(): void
    {
        $this->rule('new_issue');

        $this->ingest([Payloads::exception()]);
        $this->ingest([Payloads::exception()]);

        Mail::assertSent(AlertMail::class, 1);
        Mail::assertSent(AlertMail::class, fn (AlertMail $m) => $m->hasTo('ops@example.com')
            && str_contains($m->subjectLine, 'RuntimeException'));
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://hooks.slack.test/abc' && str_contains($r['text'], 'RuntimeException'));
        Http::assertSent(fn (Request $r) => $r->url() === 'https://example.test/hook' && $r['rule']['type'] === 'new_issue'
            && $r['app'] === config('app.name') && str_contains($r['url'], '/laracheck/issues/'));
        $this->assertSame(1, Db::table('alert_notifications')->count());
    }

    public function test_regression_rule_fires_when_a_resolved_issue_comes_back(): void
    {
        $this->rule('regression', ['channels' => [['type' => 'email', 'target' => 'ops@example.com']]]);

        $this->ingest([Payloads::exception()]);
        Mail::assertNothingSent();

        Issue::first()->update(['status' => 'resolved']);
        $this->ingest([Payloads::exception()]);

        Mail::assertSent(AlertMail::class, fn (AlertMail $m) => str_contains($m->subjectLine, 'Regression'));
    }

    public function test_disabled_rules_stay_silent(): void
    {
        $this->rule('new_issue', ['enabled' => false]);

        $this->ingest([Payloads::exception()]);

        Mail::assertNothingSent();
        Http::assertNothingSent();
    }

    public function test_error_count_rule_fires_when_threshold_reached_and_respects_cooldown(): void
    {
        $this->rule('error_count', ['threshold' => 3, 'window_minutes' => 5, 'cooldown_minutes' => 30,
            'channels' => [['type' => 'email', 'target' => 'ops@example.com']]]);

        $this->ingest([Payloads::exception(), Payloads::exception()]);
        $this->artisan('laracheck:alerts')->assertSuccessful();
        Mail::assertNothingSent();

        $this->ingest([Payloads::exception()]);
        $this->artisan('laracheck:alerts')->assertSuccessful();
        Mail::assertSent(AlertMail::class, 1);

        $this->ingest([Payloads::exception()]);
        $this->artisan('laracheck:alerts')->assertSuccessful();
        Mail::assertSent(AlertMail::class, 1);

        $this->travel(31)->minutes();
        $this->ingest(array_fill(0, 3, Payloads::exception()));
        $this->artisan('laracheck:alerts')->assertSuccessful();
        Mail::assertSent(AlertMail::class, 2);
    }

    public function test_events_outside_the_window_do_not_count(): void
    {
        $this->rule('error_count', ['threshold' => 2, 'window_minutes' => 5]);

        $this->ingest([Payloads::exception(['timestamp' => now()->subMinutes(10)->getTimestamp()])]);
        $this->ingest([Payloads::exception()]);
        $this->artisan('laracheck:alerts');

        Mail::assertNothingSent();
    }

    public function test_slow_requests_rule_uses_the_p95_duration(): void
    {
        $this->rule('slow_requests', ['threshold' => 1000, 'window_minutes' => 5]);

        $fast = array_map(fn () => Payloads::request(['duration_ms' => 100]), range(1, 18));
        $this->ingest([...$fast, Payloads::request(['duration_ms' => 5000]), Payloads::request(['duration_ms' => 5000])]);
        $this->artisan('laracheck:alerts');
        Mail::assertSent(AlertMail::class, fn (AlertMail $m) => str_contains($m->body, 'p95'));
    }

    public function test_slow_requests_rule_ignores_rare_outliers(): void
    {
        $this->rule('slow_requests', ['threshold' => 1000, 'window_minutes' => 5]);

        $fast = array_map(fn () => Payloads::request(['duration_ms' => 100]), range(1, 99));
        $this->ingest([...$fast, Payloads::request(['duration_ms' => 9000])]);
        $this->artisan('laracheck:alerts');

        Mail::assertNothingSent();
    }

    public function test_failed_jobs_and_scheduled_tasks_rules(): void
    {
        $this->rule('failed_jobs', ['threshold' => 1, 'channels' => [['type' => 'email', 'target' => 'jobs@example.com']]]);
        $this->rule('failed_scheduled_tasks', ['threshold' => 1, 'channels' => [['type' => 'email', 'target' => 'cron@example.com']]]);

        $this->ingest([Payloads::job(), Payloads::scheduledTask()]);
        $this->artisan('laracheck:alerts');
        Mail::assertNothingSent();

        $this->ingest([Payloads::job(['status' => 'failed']), Payloads::scheduledTask(['status' => 'failed', 'exit_code' => 1])]);
        $this->artisan('laracheck:alerts');

        Mail::assertSent(AlertMail::class, fn (AlertMail $m) => $m->hasTo('jobs@example.com'));
        Mail::assertSent(AlertMail::class, fn (AlertMail $m) => $m->hasTo('cron@example.com'));
    }

    public function test_a_failing_channel_does_not_block_the_others(): void
    {
        Http::fake(['hooks.slack.test/*' => Http::response('boom', 500), '*' => Http::response('ok')]);
        $this->rule('new_issue');

        $this->ingest([Payloads::exception()]);

        Mail::assertSent(AlertMail::class, 1);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://example.test/hook');
    }

    public function test_an_alert_raised_while_handling_a_request_is_not_recorded_as_app_traffic(): void
    {
        $this->rule('new_issue');
        Route::get('/boom', fn () => throw new \RuntimeException('boom'));

        $this->get('/boom');

        Mail::assertSent(AlertMail::class, 1);
        $this->assertSame(0, Db::table('notification_events')->count());
        $this->assertSame(0, Db::table('outgoing_request_events')->count());
    }
}
