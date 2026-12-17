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

    public function test_issue_rules_can_watch_only_frontend_errors(): void
    {
        $this->rule('new_issue', ['filters' => ['platform' => 'javascript'], 'channels' => [['type' => 'email', 'target' => 'ops@example.com']]]);

        $this->ingest([Payloads::exception()]);
        Mail::assertNothingSent();

        $this->ingest([Payloads::exception(['platform' => 'javascript', 'exception' => ['class' => 'TypeError', 'message' => 'x is undefined']])]);
        Mail::assertSent(AlertMail::class, fn (AlertMail $m) => str_contains($m->subjectLine, 'TypeError'));
    }

    public function test_issue_rules_can_match_the_message(): void
    {
        $this->rule('new_issue', ['filters' => ['message' => 'payment'], 'channels' => [['type' => 'email', 'target' => 'ops@example.com']]]);

        $this->ingest([Payloads::exception()]);
        Mail::assertNothingSent();

        $this->ingest([Payloads::exception(['exception' => ['class' => 'App\\Exceptions\\GatewayError', 'message' => 'Payment gateway timeout']])]);
        Mail::assertSent(AlertMail::class, 1);
    }

    public function test_error_count_can_count_only_frontend_errors(): void
    {
        $this->rule('error_count', ['threshold' => 2, 'filters' => ['platform' => 'javascript']]);

        $this->ingest([Payloads::exception(), Payloads::exception(), Payloads::exception(['platform' => 'javascript', 'exception' => ['class' => 'TypeError']])]);
        $this->artisan('laracheck:alerts');
        Mail::assertNothingSent();

        $this->ingest([Payloads::exception(['platform' => 'javascript', 'exception' => ['class' => 'TypeError']])]);
        $this->artisan('laracheck:alerts');
        Mail::assertSent(AlertMail::class, fn (AlertMail $m) => str_contains($m->body, 'JavaScript'));
    }

    public function test_issue_spike_fires_when_one_issue_repeats(): void
    {
        $this->rule('issue_spike', ['threshold' => 3]);

        $this->ingest([Payloads::exception(), Payloads::exception(['exception' => ['class' => 'LogicException']]), Payloads::exception()]);
        $this->artisan('laracheck:alerts');
        Mail::assertNothingSent();

        $this->ingest([Payloads::exception()]);
        $this->artisan('laracheck:alerts');
        Mail::assertSent(AlertMail::class, fn (AlertMail $m) => str_contains($m->subjectLine, 'RuntimeException')
            && str_contains((string) $m->link, '/laracheck/issues/'.Issue::where('exception_class', 'RuntimeException')->value('id')));
    }

    public function test_error_rate_rule_with_a_route_filter(): void
    {
        $this->rule('error_rate', ['threshold' => 50, 'filters' => ['route' => 'checkout']]);

        $this->ingest([
            Payloads::request(['route' => 'checkout', 'status' => 500]), Payloads::request(['route' => 'checkout']),
            Payloads::request(['route' => 'home', 'status' => 500]), Payloads::request(['route' => 'home', 'status' => 500]),
        ]);
        $this->artisan('laracheck:alerts');

        Mail::assertSent(AlertMail::class, fn (AlertMail $m) => str_contains($m->body, '50%'));
    }

    public function test_slow_queries_rule_for_one_table(): void
    {
        $this->rule('slow_queries', ['threshold' => 1, 'filters' => ['duration_ms' => 200, 'table' => 'orders']]);

        $this->ingest([
            Payloads::query(['sql' => 'select * from "users"', 'duration_ms' => 900]),
            Payloads::query(['sql' => 'select * from "orders"', 'duration_ms' => 150]),
            Payloads::query(['sql' => 'select * from "orders_archive"', 'duration_ms' => 900]),
        ]);
        $this->artisan('laracheck:alerts');
        Mail::assertNothingSent();

        $this->ingest([Payloads::query(['sql' => 'update `orders` set `paid` = ? where `id` = ?', 'duration_ms' => 250])]);
        $this->artisan('laracheck:alerts');
        Mail::assertSent(AlertMail::class, fn (AlertMail $m) => str_contains($m->body, 'orders') && str_contains($m->body, '200 ms'));
    }

    public function test_table_queries_rule_counts_queries_touching_the_table(): void
    {
        $this->rule('table_queries', ['threshold' => 3, 'filters' => ['table' => 'payments']]);

        $this->ingest([
            Payloads::query(['sql' => 'select * from "payments" where "id" = ?']),
            Payloads::query(['sql' => 'insert into payments (amount) values (?)']),
            Payloads::query(['sql' => 'select * from "users" join "payments" on "payments"."user_id" = "users"."id"']),
            Payloads::query(['sql' => 'select * from "payment_methods"']),
        ]);
        $this->artisan('laracheck:alerts');

        Mail::assertSent(AlertMail::class, 1);
    }

    public function test_n_plus_one_rule(): void
    {
        config(['laracheck.n_plus_one_threshold' => 5]);
        $this->rule('n_plus_one', ['threshold' => 1, 'filters' => ['table' => 'comments']]);
        $trace = (string) \Illuminate\Support\Str::uuid();

        $this->ingest(array_map(fn () => Payloads::query(['trace_id' => $trace, 'sql' => 'select * from "users" where "id" = ?']), range(1, 6)));
        $this->artisan('laracheck:alerts');
        Mail::assertNothingSent();

        $this->ingest(array_map(fn () => Payloads::query(['trace_id' => $trace, 'sql' => 'select * from "comments" where "post_id" = ?']), range(1, 6)));
        $this->artisan('laracheck:alerts');
        Mail::assertSent(AlertMail::class, 1);
    }

    public function test_failed_job_outgoing_http_and_notification_rules_with_filters(): void
    {
        $this->rule('failed_jobs', ['threshold' => 1, 'filters' => ['job' => 'Invoice'], 'channels' => [['type' => 'email', 'target' => 'jobs@example.com']]]);
        $this->rule('failed_outgoing', ['threshold' => 2, 'filters' => ['host' => 'stripe'], 'channels' => [['type' => 'email', 'target' => 'http@example.com']]]);
        $this->rule('failed_notifications', ['threshold' => 1, 'channels' => [['type' => 'email', 'target' => 'mail@example.com']]]);

        $this->ingest([
            Payloads::job(['job' => 'App\\Jobs\\SyncStock', 'status' => 'failed']),
            Payloads::outgoingRequest(['url' => 'https://api.stripe.com/v1/charges', 'status' => 502]),
            Payloads::outgoingRequest(['url' => 'https://api.stripe.com/v1/refunds', 'status' => null, 'failed' => true]),
            Payloads::outgoingRequest(['url' => 'https://api.github.com/repos', 'status' => 500]),
            Payloads::notification(['failed' => true]),
        ]);
        $this->artisan('laracheck:alerts');

        Mail::assertNotSent(AlertMail::class, fn (AlertMail $m) => $m->hasTo('jobs@example.com'));
        Mail::assertSent(AlertMail::class, fn (AlertMail $m) => $m->hasTo('http@example.com'));
        Mail::assertSent(AlertMail::class, fn (AlertMail $m) => $m->hasTo('mail@example.com'));
    }

    public function test_rule_form_stores_only_the_filters_of_the_chosen_type(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/laracheck/alerts', [
            'name' => 'Slow orders', 'type' => 'slow_queries', 'threshold' => 1, 'emails' => 'ops@example.com',
            'filters' => ['duration_ms' => '300', 'table' => 'orders', 'platform' => 'javascript', 'host' => 'x'],
        ])->assertRedirect('/laracheck/alerts');

        $this->assertEquals(['duration_ms' => 300, 'table' => 'orders'], AlertRule::sole()->filters);
        $this->actingAs($admin)->get('/laracheck/alerts')->assertOk()->assertSee('orders')->assertSee('300 ms');
        $this->actingAs($admin)->get('/laracheck/alerts/'.AlertRule::sole()->id.'/edit')->assertOk()->assertSee('value="orders"', false);
    }

    public function test_rule_form_validates_required_and_malformed_filters(): void
    {
        $admin = $this->admin();
        $base = ['name' => 'x', 'threshold' => 1, 'emails' => 'ops@example.com'];

        $this->actingAs($admin)->post('/laracheck/alerts', $base + ['type' => 'slow_queries'])->assertSessionHasErrors('filters.duration_ms');
        $this->actingAs($admin)->post('/laracheck/alerts', $base + ['type' => 'table_queries'])->assertSessionHasErrors('filters.table');
        $this->actingAs($admin)->post('/laracheck/alerts', $base + ['type' => 'table_queries', 'filters' => ['table' => 'users; drop']])->assertSessionHasErrors('filters.table');
        $this->actingAs($admin)->post('/laracheck/alerts', $base + ['type' => 'new_issue', 'filters' => ['platform' => 'ruby']])->assertSessionHasErrors('filters.platform');
        $this->assertSame(0, AlertRule::count());
    }
}
