<?php

namespace Phpguard\Laracheck\Tests;

use Phpguard\Laracheck\Models\Issue;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Tests\Support\Payloads;

class IssueWorkflowTest extends TestCase
{
    private Issue $issue;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store([Payloads::exception()]);
        $this->issue = Issue::sole();
    }

    private function activity(): array
    {
        return Db::table('issue_activities')->orderBy('id')->get(['type', 'author', 'body'])->map(fn ($a) => (array) $a)->all();
    }

    public function test_issues_can_be_assigned_and_filtered_by_assignee(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post("/laracheck/issues/{$this->issue->id}/assign", ['assignee' => 'dev@example.com'])->assertRedirect();
        $this->assertSame('dev@example.com', $this->issue->fresh()->assignee);

        $this->store([Payloads::exception(['exception' => ['class' => 'LogicException']])]);
        $this->actingAs($admin)->get('/laracheck/issues?assignee=dev@example.com')->assertOk()->assertSee('RuntimeException')->assertDontSee('LogicException');
        $this->actingAs($admin)->get('/laracheck/issues?assignee=none')->assertOk()->assertSee('LogicException')->assertDontSee('>RuntimeException<', false);

        $this->actingAs($admin)->post("/laracheck/issues/{$this->issue->id}/assign", ['assignee' => 'admin@example.com'])->assertRedirect();
        $this->actingAs($admin)->get('/laracheck/issues?assignee=me')->assertOk()->assertSee('RuntimeException');

        $this->assertSame(['assign', 'assign'], array_column($this->activity(), 'type'));
    }

    public function test_comments_and_status_changes_form_the_issue_history(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post("/laracheck/issues/{$this->issue->id}/comments", ['body' => 'Happens only with PayPal.'])->assertRedirect();
        $this->actingAs($admin)->patch("/laracheck/issues/{$this->issue->id}", ['status' => 'resolved'])->assertRedirect();
        $this->actingAs($admin)->post("/laracheck/issues/{$this->issue->id}/comments", ['body' => ''])->assertSessionHasErrors('body');

        $this->assertSame([
            ['type' => 'comment', 'author' => 'admin@example.com', 'body' => 'Happens only with PayPal.'],
            ['type' => 'status', 'author' => 'admin@example.com', 'body' => 'resolved'],
        ], $this->activity());

        $this->actingAs($admin)->get("/laracheck/issues/{$this->issue->id}")
            ->assertOk()->assertSee('Happens only with PayPal.')->assertSee('admin@example.com');
    }

    public function test_ignoring_for_a_while_reopens_the_issue_when_the_time_is_up(): void
    {
        $this->actingAs($this->admin())->patch("/laracheck/issues/{$this->issue->id}", ['status' => 'ignored', 'snooze' => '24h'])->assertRedirect();
        $this->assertSame('ignored', $this->issue->fresh()->status);

        $this->store([Payloads::exception()]);
        $this->assertSame('ignored', $this->issue->fresh()->status);

        $this->travel(25)->hours();
        $this->store([Payloads::exception()]);
        $this->assertSame('unresolved', $this->issue->fresh()->status);
    }

    public function test_ignoring_until_more_events_reopens_after_that_many(): void
    {
        $this->actingAs($this->admin())->patch("/laracheck/issues/{$this->issue->id}", ['status' => 'ignored', 'snooze' => 'events:10'])->assertRedirect();

        $this->store(array_fill(0, 9, Payloads::exception()));
        $this->assertSame('ignored', $this->issue->fresh()->status);

        $this->store([Payloads::exception()]);
        $this->assertSame('unresolved', $this->issue->fresh()->status);
    }

    public function test_a_github_issue_can_be_created_with_the_details_filled_in(): void
    {
        config(['laracheck.github_repository' => 'acme/shop']);

        $html = $this->actingAs($this->admin())->get("/laracheck/issues/{$this->issue->id}")->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#https://github\.com/acme/shop/issues/new\?title=[^"]*RuntimeException#', $html);
        $this->assertStringContainsString(urlencode('Order 123 could not be processed'), html_entity_decode($html));
    }

    public function test_an_external_issue_link_can_be_saved(): void
    {
        $this->actingAs($this->admin())->post("/laracheck/issues/{$this->issue->id}/link", ['external_url' => 'https://linear.app/acme/issue/SHOP-12'])->assertRedirect();
        $this->assertSame('https://linear.app/acme/issue/SHOP-12', $this->issue->fresh()->external_url);

        $this->actingAs($this->admin())->post("/laracheck/issues/{$this->issue->id}/link", ['external_url' => 'javascript:alert(1)'])->assertSessionHasErrors('external_url');
    }
}
