<?php

namespace Phpguard\Laracheck\Tests;

use Illuminate\Support\Str;
use Phpguard\Laracheck\Models\AlertRule;
use Phpguard\Laracheck\Tests\Support\Payloads;

class SearchTest extends TestCase
{
    public function test_every_listing_filters_by_the_search_box(): void
    {
        $this->store([
            Payloads::request(['route' => 'orders/{order}']), Payloads::request(['route' => 'invoices']),
            Payloads::job(['job' => 'App\\Jobs\\SyncStock']), Payloads::job(['job' => 'App\\Jobs\\SendInvoice']),
            Payloads::scheduledTask(['task' => 'php artisan backup:run']), Payloads::scheduledTask(['task' => 'php artisan reports:daily']),
            Payloads::outgoingRequest(['url' => 'https://api.stripe.com/v1/charges']), Payloads::outgoingRequest(['url' => 'https://api.github.com/repos']),
            Payloads::notification(['name' => 'App\\Mail\\InvoiceMail']), Payloads::notification(['name' => 'App\\Mail\\WelcomeMail']),
            Payloads::query(['sql' => 'select * from "orders"']), Payloads::query(['sql' => 'select * from "invoices"']),
        ]);
        AlertRule::create(['name' => 'Production errors', 'type' => 'new_issue', 'channels' => [['type' => 'email', 'target' => 'a@b.c']]]);
        AlertRule::create(['name' => 'Slow checkout', 'type' => 'new_issue', 'channels' => [['type' => 'email', 'target' => 'a@b.c']]]);
        $admin = $this->admin();

        $this->actingAs($admin)->get('/laracheck/requests?q=ORDERS')->assertOk()->assertSee('orders/{order}')->assertDontSee('>invoices<', false);
        $this->actingAs($admin)->get('/laracheck/jobs?q=sync')->assertOk()->assertSee('SyncStock')->assertDontSee('SendInvoice');
        $this->actingAs($admin)->get('/laracheck/scheduled?q=backup')->assertOk()->assertSee('backup:run')->assertDontSee('reports:daily');
        $this->actingAs($admin)->get('/laracheck/outgoing?q=stripe')->assertOk()->assertSee('api.stripe.com')->assertDontSee('api.github.com');
        $this->actingAs($admin)->get('/laracheck/notifications?q=welcome')->assertOk()->assertSee('WelcomeMail')->assertDontSee('InvoiceMail');
        $this->actingAs($admin)->get('/laracheck/queries/all?q=invoices')->assertOk()->assertSee('&quot;invoices&quot;', false)->assertDontSee('&quot;orders&quot;', false);
        $this->actingAs($admin)->get('/laracheck/alerts?q=checkout')->assertOk()->assertSee('Slow checkout')->assertDontSee('Production errors');
    }

    public function test_like_wildcards_in_the_search_term_are_literal(): void
    {
        $this->store([Payloads::job(['job' => 'App\\Jobs\\SyncStock'])]);

        $this->actingAs($this->admin())->get('/laracheck/jobs?q=%25')->assertOk()->assertDontSee('SyncStock');
        $this->actingAs($this->admin())->get('/laracheck/jobs?q=_')->assertOk()->assertDontSee('SyncStock');
    }

    public function test_the_search_box_keeps_the_other_filters(): void
    {
        $this->actingAs($this->admin())->get('/laracheck/requests?period=7d&sort=p95')
            ->assertOk()
            ->assertSee('name="period" value="7d"', false)
            ->assertSee('name="sort" value="p95"', false);
    }

    public function test_global_search_finds_issues_routes_queries_jobs_and_pages(): void
    {
        $this->store([
            Payloads::exception(['exception' => ['class' => 'App\\Exceptions\\PaymentDeclined', 'message' => 'Card declined']]),
            Payloads::request(['route' => 'payments/{payment}']),
            Payloads::query(['sql' => 'select * from "payments" where "id" = ?']),
            Payloads::job(['job' => 'App\\Jobs\\CapturePayment']),
        ]);

        $json = $this->actingAs($this->admin())->getJson('/laracheck/search?q=payment')->assertOk()->json();
        $found = collect($json['results'])->groupBy('group')->map(fn ($items) => $items->pluck('title')->all());

        $this->assertContains('App\\Exceptions\\PaymentDeclined', $found['Issues']);
        $this->assertContains('GET payments/{payment}', $found['Requests']);
        $this->assertStringContainsString('"payments"', $found['Queries'][0]);
        $this->assertContains('App\\Jobs\\CapturePayment', $found['Jobs']);

        $pages = $this->actingAs($this->admin())->getJson('/laracheck/search?q=queu')->json('results');
        $this->assertSame('Queues & jobs', $pages[0]['title']);
        $this->assertStringEndsWith('/laracheck/jobs', $pages[0]['url']);
    }

    public function test_global_search_jumps_straight_to_a_trace_id(): void
    {
        $trace = (string) Str::uuid();
        $this->store([Payloads::request(['trace_id' => $trace])]);

        $results = $this->actingAs($this->admin())->getJson('/laracheck/search?q='.strtoupper($trace))->json('results');

        $this->assertSame(route('laracheck.traces.show', $trace), $results[0]['url']);
    }

    public function test_global_search_needs_dashboard_access(): void
    {
        $this->getJson('/laracheck/search?q=x')->assertForbidden();
    }
}
