<?php

namespace Phpguard\Laracheck\Tests;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Phpguard\Laracheck\Facades\Laracheck;
use Phpguard\Laracheck\Models\Issue;
use Phpguard\Laracheck\Recorder;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Tests\Support\Payloads;
use RuntimeException;

class BrowserTest extends TestCase
{
    private string $session;

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = (string) Str::uuid();
    }

    public function test_the_sdk_is_public_and_cached_for_good(): void
    {
        $this->get('/laracheck/sdk/browser.js')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/javascript; charset=UTF-8')
            ->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');
        $this->get('/laracheck/sdk/recorder.js')->assertOk();
        $this->get('/laracheck/sdk/laracheck.css')->assertNotFound();
    }

    public function test_html_pages_get_the_sdk_with_their_trace_id(): void
    {
        Route::get('/shop', fn () => '<!DOCTYPE html><html><head><title>Shop</title></head><body>Hi</body></html>');
        Route::get('/api/items', fn () => ['items' => []]);

        $response = $this->get('/shop')->assertOk();
        $trace = app(Recorder::class)->traceId();

        $this->assertStringContainsString('/laracheck/sdk/browser.js', $response->getContent());
        $this->assertStringContainsString('data-trace="'.$trace.'"', $response->getContent());
        $this->assertStringContainsString('data-endpoint="'.url('laracheck/ingest').'"', $response->getContent());
        $this->assertStringNotContainsString('laracheck/sdk', $this->get('/api/items')->getContent());
    }

    public function test_the_sdk_goes_after_the_charset_declaration(): void
    {
        Route::get('/shop', fn () => '<html><head data-x="1">'."\n".'<meta charset="utf-8"><title>Shop</title></head><body></body></html>');

        $this->assertMatchesRegularExpression('#<meta charset="utf-8"><script src="[^"]+/laracheck/sdk/browser\.js#', $this->get('/shop')->getContent());
    }

    public function test_injection_can_be_turned_off_in_favour_of_the_blade_directive(): void
    {
        config(['laracheck.browser.inject' => false]);
        Route::get('/shop', fn () => '<html><head></head><body></body></html>');

        $this->assertStringNotContainsString('laracheck/sdk', $this->get('/shop')->getContent());
        $this->assertStringContainsString('/laracheck/sdk/browser.js', Blade::render('@laracheckBrowser'));
    }

    public function test_nothing_is_injected_when_the_browser_sdk_is_disabled(): void
    {
        config(['laracheck.browser.enabled' => false]);
        Route::get('/shop', fn () => '<html><head></head><body></body></html>');

        $this->assertStringNotContainsString('laracheck/sdk', $this->get('/shop')->getContent());
        $this->assertSame('', Blade::render('@laracheckBrowser'));
        $this->postJson('/laracheck/ingest', $this->payload([$this->error()]))->assertNotFound();
    }

    public function test_frontend_errors_become_javascript_issues_tied_to_the_session(): void
    {
        $this->postJson('/laracheck/ingest', $this->payload([$this->error()]))->assertNoContent();

        $issue = Issue::sole();
        $this->assertSame('javascript', $issue->platform);
        $this->assertSame('TypeError', $issue->exception_class);
        $this->assertSame("Cannot read properties of undefined (reading 'total')", $issue->message);

        $event = $issue->events()->sole();
        $this->assertSame($this->session, $event->session_id);
        $this->assertSame('https://shop.test/build/assets/app-4f1a2b.js', $event->payload['exception']['frames'][0]['file']);
        $this->assertTrue($event->payload['exception']['frames'][0]['in_app']);
        $this->assertSame('fetch', $event->payload['breadcrumbs'][0]['type']);

        $session = Db::table('browser_sessions')->where('id', $this->session)->first();
        $this->assertSame(1, (int) $session->errors_count);
        $this->assertSame('https://shop.test/cart', $session->entry_url);
    }

    public function test_the_same_frontend_error_is_one_issue_across_deploys(): void
    {
        $this->postJson('/laracheck/ingest', $this->payload([$this->error()]))->assertNoContent();
        $this->postJson('/laracheck/ingest', $this->payload([$this->error(['frames' => [
            ['function' => 'renderCart', 'file' => 'https://shop.test/build/assets/app-99c0d1.js', 'line' => 3, 'column' => 7],
        ]])]))->assertNoContent();

        $this->assertSame(1, Issue::count());
        $this->assertSame(2, Issue::sole()->events_count);
    }

    public function test_different_properties_on_undefined_are_different_issues(): void
    {
        $this->postJson('/laracheck/ingest', $this->payload([
            $this->error(),
            $this->error(['message' => "Cannot read properties of undefined (reading 'forEach')"]),
        ]))->assertNoContent();

        $this->assertSame(2, Issue::count());
    }

    public function test_the_browser_clock_offset_stays_stable_between_payloads(): void
    {
        $this->postJson('/laracheck/ingest', $this->payload([]) + ['sent_at' => $this->ms() - 60_000])->assertNoContent();
        // network jitter: a slightly different offset must not move everything already on the timeline
        $this->postJson('/laracheck/ingest', $this->payload([]) + ['sent_at' => $this->ms() - 60_400])->assertNoContent();
        $first = (int) Db::table('browser_sessions')->value('clock_skew_ms');
        $this->assertEqualsWithDelta(60_000, $first, 300);

        // the user's clock really changed
        $this->postJson('/laracheck/ingest', $this->payload([]) + ['sent_at' => $this->ms() + 3_600_000])->assertNoContent();
        $this->assertEqualsWithDelta(-3_600_000, (int) Db::table('browser_sessions')->value('clock_skew_ms'), 300);
    }

    public function test_the_timeline_shows_each_error_with_its_own_message_and_requests_at_their_start(): void
    {
        $trace = (string) Str::uuid();
        $this->store([Payloads::request(['trace_id' => $trace, 'session_id' => $this->session, 'route' => 'api/cart',
            'duration_ms' => 3000, 'timestamp' => microtime(true)])]);
        $this->postJson('/laracheck/ingest', $this->payload([
            $this->error(['timestamp' => $this->ms() - 1000, 'message' => "Cannot read properties of undefined (reading 'total')"]),
        ]))->assertNoContent();

        $html = $this->actingAs($this->admin())->get('/laracheck/sessions/'.$this->session)->assertOk()->getContent();

        // the request started 3 s ago, the error happened 1 s ago: request first
        $this->assertLessThan(strpos($html, 'data-kind="error"'), strpos($html, 'data-kind="request"'));
        $this->assertStringContainsString("(reading &#039;total&#039;)", $html);
    }

    public function test_noise_from_cross_origin_scripts_and_extensions_is_dropped(): void
    {
        $this->postJson('/laracheck/ingest', $this->payload([
            $this->error(['name' => 'Error', 'message' => 'Script error.', 'frames' => []]),
            $this->error(['frames' => [['function' => 'x', 'file' => 'chrome-extension://abc/content.js', 'line' => 1, 'column' => 1]]]),
        ]))->assertNoContent();

        $this->assertSame(0, Issue::count());
    }

    public function test_page_views_link_the_session_to_the_server_request_that_rendered_the_page(): void
    {
        $trace = (string) Str::uuid();
        $this->store([Payloads::request(['trace_id' => $trace, 'route' => 'cart', 'url' => 'https://shop.test/cart'])]);

        $this->postJson('/laracheck/ingest', $this->payload([
            ['type' => 'pageview', 'url' => 'https://shop.test/cart', 'title' => 'Cart', 'trace_id' => $trace, 'timestamp' => $this->ms()],
        ]))->assertNoContent();

        $this->assertSame(1, (int) Db::table('browser_sessions')->value('page_views'));
        $this->actingAs($this->admin())->get('/laracheck/sessions/'.$this->session)
            ->assertOk()
            ->assertSee('https://shop.test/cart')
            ->assertSee(route('laracheck.traces.show', $trace));
        $this->actingAs($this->admin())->get('/laracheck/traces/'.$trace)
            ->assertOk()->assertSee(route('laracheck.sessions.show', $this->session));
    }

    public function test_server_requests_carrying_the_session_cookie_are_linked_to_it(): void
    {
        $storage = Laracheck::fake();
        Route::get('/checkout', fn () => throw new RuntimeException('Payment gateway down'));

        $response = $this->withUnencryptedCookie('laracheck_sid', $this->session)->get('/checkout');

        $response->assertHeader('X-Laracheck-Trace', $storage->events('request')[0]['trace_id']);
        $this->assertSame($this->session, $storage->events('request')[0]['session_id']);
        $this->assertSame($this->session, $storage->events('exception')[0]['session_id']);
    }

    public function test_server_exceptions_count_as_errors_of_their_session(): void
    {
        $this->postJson('/laracheck/ingest', $this->payload([]))->assertNoContent();

        $this->store([Payloads::exception(['session_id' => $this->session])]);

        $this->assertSame(1, (int) Db::table('browser_sessions')->value('errors_count'));
        $this->assertSame($this->session, Issue::sole()->events()->sole()->session_id);
    }

    public function test_the_session_header_wins_and_invalid_ids_are_ignored(): void
    {
        $storage = Laracheck::fake();
        Route::get('/api/cart', fn () => ['ok' => true]);

        $this->withHeader('X-Laracheck-Session', $this->session)->getJson('/api/cart');
        $this->withHeader('X-Laracheck-Session', 'not-a-uuid')->getJson('/api/cart');
        $this->getJson('/api/cart')->assertHeaderMissing('X-Laracheck-Trace');

        $requests = $storage->events('request');
        $this->assertSame($this->session, $requests[0]['session_id']);
        $this->assertArrayNotHasKey('session_id', $requests[1]);
    }

    public function test_stored_requests_tell_the_session_who_the_user_is(): void
    {
        $this->postJson('/laracheck/ingest', $this->payload([]))->assertNoContent();
        $this->store([Payloads::request(['session_id' => $this->session, 'user_id' => '42'])]);

        $this->assertSame('42', Db::table('browser_sessions')->value('user_id'));
        $this->assertSame($this->session, Db::table('request_events')->value('session_id'));
    }

    public function test_replay_chunks_are_stored_compressed_and_played_back_in_order(): void
    {
        $first = [['type' => 4, 'data' => ['href' => 'https://shop.test/cart', 'width' => 1280, 'height' => 800], 'timestamp' => 1000],
            ['type' => 2, 'data' => ['node' => ['type' => 0, 'childNodes' => []]], 'timestamp' => 1001]];
        $second = [['type' => 3, 'data' => ['source' => 1, 'positions' => []], 'timestamp' => 2000]];

        $this->postJson('/laracheck/ingest', $this->payload([['type' => 'replay', 'seq' => 1, 'events' => $second]]))->assertNoContent();
        $this->call('POST', '/laracheck/ingest?z=1', [], [], [], ['CONTENT_TYPE' => 'text/plain'],
            gzencode(json_encode($this->payload([['type' => 'replay', 'seq' => 0, 'events' => $first]]))))->assertNoContent();

        $this->assertTrue((bool) Db::table('browser_sessions')->value('has_replay'));

        $events = $this->actingAs($this->admin())->getJson('/laracheck/sessions/'.$this->session.'/replay')->assertOk()->json();
        $this->assertSame([1000, 1001, 2000], array_column($events, 'timestamp'));
    }

    public function test_the_replay_is_streamed_chunk_by_chunk(): void
    {
        foreach ([2, 0, 1] as $seq) {
            $this->postJson('/laracheck/ingest', $this->payload([['type' => 'replay', 'seq' => $seq,
                'events' => [['type' => 3, 'data' => ['source' => 1], 'timestamp' => 1000 + $seq * 1000]]]]))->assertNoContent();
        }

        $response = $this->actingAs($this->admin())->get('/laracheck/sessions/'.$this->session.'/replay')->assertOk();

        $this->assertInstanceOf(\Symfony\Component\HttpFoundation\StreamedResponse::class, $response->baseResponse);
        $this->assertSame([1000, 2000, 3000], array_column(json_decode($response->streamedContent(), true), 'timestamp'));
    }

    public function test_an_empty_replay_is_an_empty_list(): void
    {
        $response = $this->actingAs($this->admin())->get('/laracheck/sessions/'.$this->session.'/replay')->assertOk();

        $this->assertSame('[]', $response->streamedContent());
    }

    public function test_recording_stops_when_a_session_reaches_its_size_limit(): void
    {
        config(['laracheck.browser.replay.max_session_mb' => 0.001]); // about 1 KB
        $chunk = fn (int $seq) => ['type' => 'replay', 'seq' => $seq, 'events' => [['type' => 3, 'data' => ['text' => str_repeat('x', 800)], 'timestamp' => 1000 + $seq]]];

        $this->postJson('/laracheck/ingest', $this->payload([$chunk(0)]))->assertNoContent()->assertHeaderMissing('X-Laracheck-Replay');
        $this->postJson('/laracheck/ingest', $this->payload([$chunk(1)]))->assertNoContent()->assertHeader('X-Laracheck-Replay', 'stop');
        $this->postJson('/laracheck/ingest', $this->payload([$chunk(2)]))->assertNoContent()->assertHeader('X-Laracheck-Replay', 'stop');

        $this->assertSame(2, Db::table('browser_replay_chunks')->count()); // the chunk that crossed the limit is kept, later ones are not
    }

    public function test_bad_payloads_are_rejected(): void
    {
        $this->postJson('/laracheck/ingest', ['session' => ['id' => 'nope'], 'events' => []])->assertStatus(422);
        $this->call('POST', '/laracheck/ingest', [], [], [], ['CONTENT_TYPE' => 'text/plain'], '{broken')->assertStatus(400);

        config(['laracheck.browser.max_payload_kb' => 1]);
        $this->postJson('/laracheck/ingest', $this->payload([$this->error(['message' => str_repeat('x', 4000)])]))->assertStatus(413);
    }

    public function test_ingest_is_rate_limited_per_session_so_users_behind_one_ip_do_not_block_each_other(): void
    {
        config(['laracheck.browser.rate_limit' => 2]);

        $this->postJson('/laracheck/ingest', $this->payload([]))->assertNoContent();
        $this->postJson('/laracheck/ingest', $this->payload([]))->assertNoContent();
        $this->postJson('/laracheck/ingest', $this->payload([]))->assertStatus(429);

        // another visitor behind the same office proxy
        $this->session = (string) Str::uuid();
        $this->postJson('/laracheck/ingest', $this->payload([]))->assertNoContent();
    }

    public function test_ingest_has_a_high_safety_limit_per_ip(): void
    {
        config(['laracheck.browser.ip_rate_limit' => 3]);

        foreach (range(1, 3) as $_) {
            $this->session = (string) Str::uuid();
            $this->postJson('/laracheck/ingest', $this->payload([]))->assertNoContent();
        }
        $this->session = (string) Str::uuid();
        $this->postJson('/laracheck/ingest', $this->payload([]))->assertStatus(429);
    }

    public function test_a_failing_rate_limiter_store_lets_the_payload_through(): void
    {
        // the app's database cache deadlocks when many tabs behind one IP hit the same limiter row at once
        \Illuminate\Support\Facades\RateLimiter::shouldReceive('tooManyAttempts')->andReturn(false);
        \Illuminate\Support\Facades\RateLimiter::shouldReceive('hit')->andThrow(new \Illuminate\Database\QueryException(
            'mysql', 'insert ignore into `cache` ...', [], new \PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found')
        ));

        $this->postJson('/laracheck/ingest', $this->payload([$this->error()]))->assertNoContent();

        $this->assertSame(1, Issue::count());
    }

    public function test_rejected_payloads_are_counted_and_shown_in_the_dashboard(): void
    {
        config(['laracheck.browser.rate_limit' => 1, 'laracheck.browser.max_payload_kb' => 1]);

        $this->postJson('/laracheck/ingest', $this->payload([]))->assertNoContent();
        $this->postJson('/laracheck/ingest', $this->payload([]))->assertStatus(429);
        $this->postJson('/laracheck/ingest', $this->payload([]))->assertStatus(429);
        $this->session = (string) Str::uuid();
        $this->postJson('/laracheck/ingest', $this->payload([$this->error(['message' => str_repeat('x', 4000)])]))->assertStatus(413);

        $this->assertSame(['rate_limit' => 2, 'too_large' => 1], \Phpguard\Laracheck\Browser\IngestStats::rejectedLastHour());

        $this->actingAs($this->admin())->get('/laracheck/sessions')
            ->assertOk()->assertSee('data-ingest-rejected', false)->assertSee('3');
        $this->actingAs($this->admin())->get('/laracheck/settings')
            ->assertOk()->assertSee('LARACHECK_BROWSER_RATE_LIMIT');
    }

    public function test_no_warning_when_nothing_was_rejected(): void
    {
        $this->postJson('/laracheck/ingest', $this->payload([]))->assertNoContent();

        $this->actingAs($this->admin())->get('/laracheck/sessions')->assertOk()->assertDontSee('data-ingest-rejected', false);
    }

    public function test_sessions_list_and_session_timeline(): void
    {
        $trace = (string) Str::uuid();
        $this->store([Payloads::request(['trace_id' => $trace, 'session_id' => $this->session, 'route' => 'api/cart', 'status' => 500])]);
        $this->postJson('/laracheck/ingest', $this->payload([
            ['type' => 'pageview', 'url' => 'https://shop.test/cart', 'trace_id' => null, 'timestamp' => $this->ms()],
            $this->error(),
        ]))->assertNoContent();
        $admin = $this->admin();

        $this->actingAs($admin)->get('/laracheck/sessions')->assertOk()->assertSee('https://shop.test/cart');
        $this->actingAs($admin)->get('/laracheck/sessions?q=nothing-like-this')->assertOk()->assertDontSee('https://shop.test/cart');

        $this->actingAs($admin)->get('/laracheck/sessions/'.$this->session)
            ->assertOk()
            ->assertSee('TypeError')
            ->assertSee('api/cart')
            ->assertSee(route('laracheck.traces.show', $trace))
            ->assertSee(route('laracheck.issues.show', Issue::sole()));
    }

    public function test_issue_page_offers_the_session_replay_at_the_moment_of_the_error(): void
    {
        $this->postJson('/laracheck/ingest', $this->payload([$this->error()]))->assertNoContent();

        $this->actingAs($this->admin())->get('/laracheck/issues/'.Issue::sole()->id)
            ->assertOk()
            ->assertSee(route('laracheck.sessions.show', $this->session), false)
            ->assertSee('renderCart');
    }

    public function test_issue_list_can_show_only_frontend_or_backend_errors(): void
    {
        $this->store([Payloads::exception()]);
        $this->postJson('/laracheck/ingest', $this->payload([$this->error()]))->assertNoContent();
        $admin = $this->admin();

        $this->actingAs($admin)->get('/laracheck/issues?platform=javascript')->assertOk()->assertSee('TypeError')->assertDontSee('RuntimeException');
        $this->actingAs($admin)->get('/laracheck/issues?platform=php')->assertOk()->assertSee('RuntimeException')->assertDontSee('TypeError');
    }

    public function test_prune_removes_old_sessions_with_their_page_views_and_replays(): void
    {
        $this->postJson('/laracheck/ingest', $this->payload([
            ['type' => 'pageview', 'url' => 'https://shop.test/', 'timestamp' => $this->ms()],
            ['type' => 'replay', 'seq' => 0, 'events' => [['type' => 4, 'data' => [], 'timestamp' => 1]]],
        ]))->assertNoContent();
        Db::table('browser_sessions')->update(['last_seen_at' => now()->subDays(30)]);
        Db::table('browser_page_views')->update(['occurred_at' => now()->subDays(30)]);
        Db::table('browser_replay_chunks')->update(['occurred_at' => now()->subDays(30)]);

        $this->artisan('laracheck:prune')->assertSuccessful();

        foreach (['browser_sessions', 'browser_page_views', 'browser_replay_chunks'] as $table) {
            $this->assertSame(0, Db::table($table)->count(), $table);
        }
    }

    private function payload(array $events): array
    {
        return [
            'session' => ['id' => $this->session, 'url' => 'https://shop.test/cart', 'screen' => '1280x800', 'replay' => 'buffer'],
            'events' => $events,
        ];
    }

    private function error(array $overrides = []): array
    {
        return array_replace([
            'type' => 'error',
            'name' => 'TypeError',
            'message' => "Cannot read properties of undefined (reading 'total')",
            'stack' => "TypeError: Cannot read properties of undefined (reading 'total')\n    at renderCart (https://shop.test/build/assets/app-4f1a2b.js:1:2345)",
            'frames' => [['function' => 'renderCart', 'file' => 'https://shop.test/build/assets/app-4f1a2b.js', 'line' => 1, 'column' => 2345]],
            'url' => 'https://shop.test/cart',
            'timestamp' => $this->ms(),
            'handled' => false,
            'mechanism' => 'onerror',
            'breadcrumbs' => [['type' => 'fetch', 'message' => 'GET /api/cart', 'timestamp' => $this->ms(), 'data' => ['status' => 500, 'trace_id' => (string) Str::uuid()]]],
        ], $overrides);
    }

    private function ms(): int
    {
        return (int) floor(microtime(true) * 1000);
    }
}
