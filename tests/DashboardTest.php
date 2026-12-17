<?php

namespace Phpguard\Laracheck\Tests;

use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Phpguard\Laracheck\Models\AlertRule;
use Phpguard\Laracheck\Models\Issue;
use Phpguard\Laracheck\Models\RequestEvent;
use Phpguard\Laracheck\Tests\Support\Payloads;

class DashboardTest extends TestCase
{
    public function test_outside_local_strangers_are_refused(): void
    {
        $this->get('/laracheck')->assertForbidden();

        $stranger = (new User)->forceFill(['id' => 2, 'email' => 'someone@example.com']);
        $this->actingAs($stranger)->get('/laracheck')->assertForbidden();
    }

    public function test_guests_are_sent_to_the_app_login_page_when_it_exists(): void
    {
        Route::get('/login', fn () => 'login')->name('login');

        $this->get('/laracheck')->assertRedirect('/login');
    }

    public function test_the_local_environment_is_open(): void
    {
        $this->app['env'] = 'local';

        $this->get('/laracheck')->assertOk()->assertSee('Overview');
    }

    public function test_users_listed_in_allowed_emails_get_in(): void
    {
        $this->actingAs($this->admin())->get('/laracheck')->assertOk();
    }

    public function test_the_view_laracheck_gate_decides_for_other_users(): void
    {
        Gate::define('viewLaracheck', fn ($user) => $user->email === 'boss@example.com');

        $this->actingAs((new User)->forceFill(['id' => 3, 'email' => 'boss@example.com']))->get('/laracheck')->assertOk();
        $this->actingAs((new User)->forceFill(['id' => 4, 'email' => 'intern@example.com']))->get('/laracheck')->assertForbidden();
    }

    public function test_the_path_is_configurable(): void
    {
        $this->assertSame(url('laracheck'), route('laracheck.overview'));
    }

    public function test_assets_are_served_by_the_package(): void
    {
        $this->actingAs($this->admin())->get('/laracheck/assets/laracheck.css')
            ->assertOk()->assertHeader('Content-Type', 'text/css; charset=UTF-8');
        $this->actingAs($this->admin())->get('/laracheck/assets/geist-latin-ext.woff2')
            ->assertOk()->assertHeader('Content-Type', 'font/woff2');
        $this->actingAs($this->admin())->get('/laracheck/assets/favicon.svg')
            ->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $this->actingAs($this->admin())->get('/laracheck/assets/../../composer.json')->assertNotFound();
    }

    public function test_without_tables_the_dashboard_offers_to_create_them(): void
    {
        $this->dropLaracheckTables();

        $this->actingAs($this->admin())->get('/laracheck')->assertOk()->assertSee('Create tables');

        $this->actingAs($this->admin())->post('/laracheck/install')->assertRedirect('/laracheck');
        $this->assertTrue(Schema::hasTable('laracheck_issues'));
    }

    public function test_overview_summarises_activity(): void
    {
        $this->store([
            Payloads::request(), Payloads::request(['status' => 500]),
            Payloads::exception(),
            Payloads::job(['status' => 'failed']),
        ]);

        $this->actingAs($this->admin())->get('/laracheck')
            ->assertOk()
            ->assertSee('RuntimeException')
            ->assertSeeInOrder(['Requests', '2']);
    }

    public function test_issue_list_filters_by_status(): void
    {
        $this->store([Payloads::exception()]);
        $this->store([Payloads::exception(['exception' => ['class' => 'App\\Exceptions\\PaymentDeclined']])]);
        Issue::where('exception_class', 'App\\Exceptions\\PaymentDeclined')->update(['status' => 'resolved']);

        $this->actingAs($this->admin())->get('/laracheck/issues')
            ->assertOk()->assertSee('RuntimeException')->assertDontSee('PaymentDeclined');

        $this->actingAs($this->admin())->get('/laracheck/issues?status=resolved')
            ->assertOk()->assertSee('PaymentDeclined')->assertDontSee('RuntimeException');
    }

    public function test_issue_page_shows_stack_trace_request_and_user(): void
    {
        $this->store([Payloads::exception()]);

        $this->actingAs($this->admin())->get('/laracheck/issues/'.Issue::first()->id)
            ->assertOk()
            ->assertSee('Order 123 could not be processed')
            ->assertSee('App\\Services\\OrderService')
            ->assertSee('<span class="tok-kw">throw</span> <span class="tok-kw">new</span> <span class="tok-cls">RuntimeException</span>();', false)
            ->assertSee('https://shop.test/orders')
            ->assertSee('jane@example.com');
    }

    public function test_consecutive_vendor_frames_are_collapsed_into_one_group(): void
    {
        $event = Payloads::exception();
        $vendor = ['file' => 'vendor/laravel/framework/src/Pipeline.php', 'line' => 1, 'function' => 'handle', 'in_app' => false];
        $event['exception']['frames'] = [$event['exception']['frames'][0], $vendor, $vendor, $vendor];
        $this->store([$event]);

        $this->actingAs($this->admin())->get('/laracheck/issues/'.Issue::first()->id)
            ->assertOk()
            ->assertSee('3 framework or vendor frames');
    }

    public function test_issue_status_can_be_changed_and_issue_deleted(): void
    {
        $this->store([Payloads::exception()]);
        $issue = Issue::first();

        $this->actingAs($this->admin())->patch("/laracheck/issues/{$issue->id}", ['status' => 'resolved'])->assertRedirect();
        $this->assertSame('resolved', $issue->fresh()->status);
        $this->assertNotNull($issue->fresh()->resolved_at);

        $this->actingAs($this->admin())->patch("/laracheck/issues/{$issue->id}", ['status' => 'bogus'])->assertSessionHasErrors('status');

        $this->actingAs($this->admin())->delete("/laracheck/issues/{$issue->id}")->assertRedirect('/laracheck/issues');
        $this->assertSame(0, Issue::count());
    }

    public function test_requests_page_groups_by_route(): void
    {
        $this->store([
            Payloads::request(['route' => 'users/{user}', 'duration_ms' => 100]),
            Payloads::request(['route' => 'users/{user}', 'duration_ms' => 300]),
            Payloads::request(['route' => 'checkout', 'method' => 'POST', 'status' => 500]),
        ]);

        $this->actingAs($this->admin())->get('/laracheck/requests')->assertOk()->assertSee('users/{user}')->assertSee('checkout');
        $this->actingAs($this->admin())->get('/laracheck/requests/route?method=GET&route='.urlencode('users/{user}'))
            ->assertOk()->assertSee('users/{user}');
    }

    public function test_request_trace_shows_its_queries_outgoing_calls_and_exception(): void
    {
        $trace = (string) Str::uuid();
        $this->store([
            Payloads::request(['trace_id' => $trace]),
            Payloads::query(['trace_id' => $trace, 'sql' => 'select * from "orders" where "user_id" = ?']),
            Payloads::outgoingRequest(['trace_id' => $trace]),
            Payloads::exception(['trace_id' => $trace]),
        ]);

        $this->actingAs($this->admin())->get('/laracheck/requests/'.RequestEvent::first()->id)
            ->assertOk()
            ->assertSee('&quot;orders&quot;', false)
            ->assertSee('api.stripe.com')
            ->assertSee('RuntimeException');
    }

    public function test_queries_page_flags_n_plus_one_candidates(): void
    {
        $trace = (string) Str::uuid();
        $repeated = array_map(fn () => Payloads::query(['trace_id' => $trace, 'sql' => 'select * from "comments" where "post_id" = ?']), range(1, 6));
        $this->store([...$repeated, Payloads::query(['trace_id' => $trace, 'sql' => 'select * from "posts"'])]);

        $this->actingAs($this->admin())->get('/laracheck/queries')
            ->assertOk()
            ->assertSee('N+1')
            ->assertSee('&quot;comments&quot;', false);
    }

    public function test_jobs_scheduled_outgoing_and_mail_pages_render_their_data(): void
    {
        $this->store([
            Payloads::job(['job' => 'App\\Jobs\\SyncStock', 'status' => 'failed', 'exception' => 'Connection refused']),
            Payloads::scheduledTask(['task' => 'php artisan backup:run']),
            Payloads::outgoingRequest(['url' => 'https://api.github.com/repos']),
            Payloads::notification(['name' => 'App\\Notifications\\OrderShipped', 'kind' => 'notification']),
        ]);
        $admin = $this->admin();

        $this->actingAs($admin)->get('/laracheck/jobs')->assertOk()->assertSee('App\\Jobs\\SyncStock')->assertSee('Connection refused');
        $this->actingAs($admin)->get('/laracheck/scheduled')->assertOk()->assertSee('php artisan backup:run');
        $this->actingAs($admin)->get('/laracheck/outgoing')->assertOk()->assertSee('api.github.com');
        $this->actingAs($admin)->get('/laracheck/notifications')->assertOk()->assertSee('App\\Notifications\\OrderShipped');
    }

    public function test_every_page_renders_without_data_for_every_period(): void
    {
        $admin = $this->admin();
        foreach (['', '/issues', '/requests', '/queries', '/jobs', '/scheduled', '/outgoing', '/notifications', '/alerts', '/alerts/create'] as $page) {
            foreach (['1h', '30d'] as $period) {
                $this->actingAs($admin)->get("/laracheck{$page}?period={$period}")->assertOk();
            }
        }
    }

    public function test_alert_rules_can_be_created_updated_and_deleted(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/laracheck/alerts', [
            'name' => 'Errors', 'type' => 'error_count', 'threshold' => 10, 'window_minutes' => 5, 'cooldown_minutes' => 30,
            'emails' => "ops@example.com\ndev@example.com", 'slack_webhook' => 'https://hooks.slack.com/services/x',
        ])->assertRedirect('/laracheck/alerts');

        $rule = AlertRule::firstOrFail();
        $this->assertSame([
            ['type' => 'email', 'target' => 'ops@example.com'],
            ['type' => 'email', 'target' => 'dev@example.com'],
            ['type' => 'slack', 'target' => 'https://hooks.slack.com/services/x'],
        ], $rule->channels);

        $this->actingAs($admin)->get('/laracheck/alerts')->assertOk()->assertSee('Errors');
        $this->actingAs($admin)->get("/laracheck/alerts/{$rule->id}/edit")->assertOk()->assertSee('ops@example.com');

        $this->actingAs($admin)->put("/laracheck/alerts/{$rule->id}", [
            'name' => 'Errors', 'type' => 'error_count', 'threshold' => 20, 'window_minutes' => 5, 'cooldown_minutes' => 30,
            'emails' => 'ops@example.com',
        ])->assertRedirect();
        $this->assertSame(20.0, $rule->fresh()->threshold);

        $this->actingAs($admin)->delete("/laracheck/alerts/{$rule->id}")->assertRedirect();
        $this->assertSame(0, AlertRule::count());
    }

    public function test_alert_rule_validation(): void
    {
        $this->actingAs($this->admin())->post('/laracheck/alerts', [
            'name' => 'Bad', 'type' => 'error_count', 'emails' => 'not-an-email',
        ])->assertSessionHasErrors(['threshold', 'emails']);

        $this->actingAs($this->admin())->post('/laracheck/alerts', [
            'name' => 'No channel', 'type' => 'new_issue',
        ])->assertSessionHasErrors('emails');
    }
}
