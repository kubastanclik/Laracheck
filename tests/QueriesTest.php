<?php

namespace Phpguard\Laracheck\Tests;

use Illuminate\Support\Str;
use Phpguard\Laracheck\Tests\Support\Payloads;

class QueriesTest extends TestCase
{
    public function test_overview_shows_n_plus_one_slow_and_all_queries_ten_each(): void
    {
        $events = [];
        foreach (range(1, 12) as $i) {
            $trace = (string) Str::uuid();
            foreach (range(1, 6) as $_) {
                $events[] = Payloads::query(['trace_id' => $trace, 'sql' => "select * from \"repeated_{$i}\" where id = ?"]);
            }
            $events[] = Payloads::query(['sql' => "select * from \"slow_{$i}\"", 'duration_ms' => 500 + $i]);
        }
        $this->store($events);

        $html = $this->actingAs($this->admin())->get('/laracheck/queries')
            ->assertOk()
            ->assertSee('N+1')
            ->assertSee('Slow queries')
            ->assertSee('All queries')
            ->assertSee(route('laracheck.queries.list', 'n-plus-one'))
            ->assertSee(route('laracheck.queries.list', 'slow'))
            ->assertSee(route('laracheck.queries.list', 'all'))
            ->getContent();

        $this->assertSame(10, substr_count($html, 'data-section="n-plus-one"'));
        $this->assertSame(10, substr_count($html, 'data-section="slow"'));
        $this->assertSame(10, substr_count($html, 'data-section="all"'));
    }

    public function test_slow_queries_use_the_configured_threshold(): void
    {
        config(['laracheck.slow_query_ms' => 100]);
        $this->store([
            Payloads::query(['sql' => 'select * from "reports"', 'duration_ms' => 250]),
            Payloads::query(['sql' => 'select * from "users"', 'duration_ms' => 2]),
        ]);

        $this->actingAs($this->admin())->get('/laracheck/queries/slow')
            ->assertOk()
            ->assertSee('&quot;reports&quot;', false)
            ->assertDontSee('&quot;users&quot;', false);
    }

    public function test_full_listings_are_paginated_without_the_ten_row_limit(): void
    {
        $this->store(array_map(fn ($i) => Payloads::query(['sql' => "select * from \"t{$i}\""]), range(1, 40)));

        $html = $this->actingAs($this->admin())->get('/laracheck/queries/all')->assertOk()->getContent();
        $this->assertSame(30, substr_count($html, 'data-section="all"'));

        $html = $this->actingAs($this->admin())->get('/laracheck/queries/all?page=2')->assertOk()->getContent();
        $this->assertSame(10, substr_count($html, 'data-section="all"'));
    }

    public function test_n_plus_one_listing(): void
    {
        $trace = (string) Str::uuid();
        $this->store(array_map(fn () => Payloads::query(['trace_id' => $trace, 'sql' => 'select * from "comments" where "post_id" = ?']), range(1, 6)));

        $this->actingAs($this->admin())->get('/laracheck/queries/n-plus-one')
            ->assertOk()->assertSee('&quot;comments&quot;', false)->assertSee('6×');
    }

    public function test_unknown_listing_is_not_found(): void
    {
        $this->actingAs($this->admin())->get('/laracheck/queries/bogus')->assertNotFound();
    }
}
