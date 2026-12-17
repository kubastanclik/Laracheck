<?php

namespace Phpguard\Laracheck\Tests;

use Phpguard\Laracheck\Models\Issue;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Tests\Support\Payloads;

class ReleasesTest extends TestCase
{
    public function test_a_new_release_in_the_data_registers_a_deploy_once(): void
    {
        $this->store([Payloads::request()], ['release' => 'v2.1.0']);
        $this->store([Payloads::request()], ['release' => 'v2.1.0']);
        $this->store([Payloads::request()], ['release' => 'v2.2.0']);

        $this->assertSame(['v2.1.0', 'v2.2.0'], Db::table('deploys')->orderBy('id')->pluck('release')->all());
    }

    public function test_the_deploy_command_records_a_deploy(): void
    {
        $this->artisan('laracheck:deploy v3.0.0 --url=https://github.com/acme/shop/releases/v3.0.0')->assertSuccessful();

        $deploy = Db::table('deploys')->sole();
        $this->assertSame('v3.0.0', $deploy->release);
        $this->assertSame('https://github.com/acme/shop/releases/v3.0.0', $deploy->url);
    }

    public function test_issues_remember_the_release_they_first_appeared_in(): void
    {
        $this->store([Payloads::exception()], ['release' => 'v1.0.0']);
        $this->store([Payloads::exception()], ['release' => 'v1.1.0']);
        $this->store([Payloads::exception(['exception' => ['class' => 'LogicException']])], ['release' => 'v1.1.0']);

        $this->assertSame('v1.0.0', Issue::where('exception_class', 'RuntimeException')->value('first_release'));

        $this->actingAs($this->admin())->get('/laracheck/issues?release=v1.1.0')
            ->assertOk()->assertSee('LogicException')->assertDontSee('>RuntimeException<', false);
    }

    public function test_resolved_in_next_release_ignores_the_old_release_and_reopens_on_a_new_one(): void
    {
        config(['laracheck.release' => 'v1.0.0']);
        $this->store([Payloads::exception()], ['release' => 'v1.0.0']);
        $issue = Issue::sole();

        $this->actingAs($this->admin())->patch("/laracheck/issues/{$issue->id}", ['status' => 'resolved_next'])->assertRedirect();
        $this->assertSame('resolved', $issue->fresh()->status);
        $this->assertSame('v1.0.0', $issue->fresh()->resolved_in_release);

        // servers still running the old code keep throwing it: expected, not a regression
        $this->store([Payloads::exception()], ['release' => 'v1.0.0']);
        $this->assertSame('resolved', $issue->fresh()->status);

        $this->store([Payloads::exception()], ['release' => 'v1.1.0']);
        $this->assertSame('unresolved', $issue->fresh()->status);
        $this->assertTrue($issue->fresh()->is_regression);
    }

    public function test_releases_page_compares_each_release_with_the_one_before(): void
    {
        $this->travelTo(now()->subHours(3));
        $this->artisan('laracheck:deploy v1.0.0');
        $this->store(array_map(fn () => Payloads::request(['duration_ms' => 100]), range(1, 5)), ['release' => 'v1.0.0']);

        $this->travelBack();
        $this->travelTo(now()->subHours(2));
        $this->artisan('laracheck:deploy v1.1.0');
        $this->store([...array_map(fn () => Payloads::request(['duration_ms' => 400]), range(1, 5)), Payloads::exception()], ['release' => 'v1.1.0']);
        $this->travelBack();

        $this->actingAs($this->admin())->get('/laracheck/releases')
            ->assertOk()->assertSeeInOrder(['v1.1.0', 'v1.0.0']);

        $deploy = Db::table('deploys')->where('release', 'v1.1.0')->first();
        $this->actingAs($this->admin())->get('/laracheck/releases/'.$deploy->id)
            ->assertOk()
            ->assertSee('RuntimeException')
            ->assertSee('400 ms')
            ->assertSee('100 ms');
    }

    public function test_charts_mark_deploys(): void
    {
        $this->artisan('laracheck:deploy v9.9.9');

        $this->actingAs($this->admin())->get('/laracheck')->assertOk()->assertSee('chart-marker', false)->assertSee('v9.9.9');
    }
}
