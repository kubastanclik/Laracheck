<?php

namespace Phpguard\Laracheck\Tests;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Phpguard\Laracheck\Browser\ReplayTrimmer;
use Phpguard\Laracheck\Support\AppSettings;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Tests\Support\Payloads;

/**
 * "Only around errors": every session is recorded, recordings of sessions without an error are deleted,
 * the others keep only a window before and after each error.
 */
class ErrorReplayTest extends TestCase
{
    private string $session;

    private int $start;

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = (string) Str::uuid();
        $this->start = (int) floor(microtime(true) * 1000) - 600_000; // the recording started 10 minutes ago
    }

    private function errorsMode(int $before = 30, int $after = 10): void
    {
        $this->actingAs($this->admin())->post('/laracheck/settings/replay', [
            'replay_mode' => 'errors', 'replay_before' => $before, 'replay_after' => $after,
        ])->assertRedirect();
    }

    /** One page, full snapshots every 20 s (as the SDK does in this mode), a mouse move every second. */
    private function record(int $seconds): void
    {
        $events = [];
        for ($s = 0; $s <= $seconds; $s++) {
            $ts = $this->start + $s * 1000;
            if ($s % 20 === 0) {
                $events[] = ['type' => 4, 'data' => ['href' => 'https://shop.test/cart', 'width' => 1280, 'height' => 800], 'timestamp' => $ts];
                $events[] = ['type' => 2, 'data' => ['node' => ['type' => 0]], 'timestamp' => $ts];
            }
            $events[] = ['type' => 3, 'data' => ['source' => 1, 'second' => $s], 'timestamp' => $ts];
        }

        foreach (array_chunk($events, 50) as $seq => $chunk) {
            $this->postJson('/laracheck/ingest', [
                'session' => ['id' => $this->session, 'url' => 'https://shop.test/cart'],
                'sent_at' => (int) floor(microtime(true) * 1000),
                'events' => [['type' => 'replay', 'seq' => $seq, 'events' => $chunk]],
            ])->assertNoContent();
        }
    }

    private function jsErrorAt(int $second): void
    {
        $this->postJson('/laracheck/ingest', [
            'session' => ['id' => $this->session, 'url' => 'https://shop.test/cart'],
            'sent_at' => (int) floor(microtime(true) * 1000),
            'events' => [['type' => 'error', 'name' => 'TypeError', 'message' => 'x is undefined', 'url' => 'https://shop.test/cart',
                'timestamp' => $this->start + $second * 1000, 'frames' => []]],
        ])->assertNoContent();
    }

    private function sessionEndedMinutesAgo(int $minutes = 5): void
    {
        Db::table('browser_sessions')->where('id', $this->session)->update(['last_seen_at' => now()->subMinutes($minutes)->format('Y-m-d H:i:s.v')]);
    }

    /** @return list<int> recorded seconds still kept (from the mouse-move events) */
    private function keptSeconds(): array
    {
        $events = json_decode($this->actingAs($this->admin())->get('/laracheck/sessions/'.$this->session.'/replay')->streamedContent(), true);

        return array_values(array_map(fn ($e) => $e['data']['second'], array_filter($events, fn ($e) => $e['type'] === 3)));
    }

    public function test_the_mode_is_chosen_in_settings_and_changes_what_the_sdk_does(): void
    {
        Route::get('/shop', fn () => '<html><head></head><body></body></html>');
        $this->assertStringContainsString('data-replay-sessions="0.1"', $this->get('/shop')->getContent());

        $this->errorsMode(45, 15);

        $this->assertSame('errors', AppSettings::get('replay.mode'));
        $html = $this->get('/shop')->getContent();
        $this->assertStringContainsString('data-replay-sessions="1"', $html);
        $this->assertStringContainsString('data-replay-checkout="20000"', $html);
        $this->actingAs($this->admin())->get('/laracheck/settings')->assertOk()->assertSee('value="45"', false)->assertSee('value="15"', false);
    }

    public function test_a_session_without_errors_loses_its_recording(): void
    {
        $this->errorsMode();
        $this->record(120);
        $this->sessionEndedMinutesAgo();

        app(ReplayTrimmer::class)->run();

        $session = Db::table('browser_sessions')->where('id', $this->session)->first();
        $this->assertFalse((bool) $session->has_replay);
        $this->assertNotNull($session->replay_finalized_at);
        $this->assertSame(0, Db::table('browser_replay_chunks')->count());
    }

    public function test_a_javascript_error_keeps_only_the_moments_around_it(): void
    {
        $this->errorsMode(before: 30, after: 10);
        $this->record(300);
        $this->jsErrorAt(130);
        $this->sessionEndedMinutesAgo();

        app(ReplayTrimmer::class)->run();

        $kept = $this->keptSeconds();
        // from the last full snapshot at or before 130 - 30 = 100 s, to 130 + 10 = 140 s
        $this->assertSame(100, $kept[0]);
        $this->assertSame(140, end($kept));
        $this->assertTrue((bool) Db::table('browser_sessions')->value('has_replay'));
    }

    public function test_a_server_exception_of_the_session_counts_too(): void
    {
        $this->errorsMode(before: 20, after: 20);
        $this->record(300);
        $skew = (int) Db::table('browser_sessions')->value('clock_skew_ms');
        $this->store([Payloads::exception(['session_id' => $this->session, 'timestamp' => ($this->start + 250_000 + $skew) / 1000])]);
        $this->sessionEndedMinutesAgo();

        app(ReplayTrimmer::class)->run();

        $kept = $this->keptSeconds();
        $this->assertSame(220, $kept[0]);
        $this->assertSame(270, end($kept));
    }

    public function test_sessions_still_going_on_are_left_alone(): void
    {
        $this->errorsMode();
        $this->record(60);

        app(ReplayTrimmer::class)->run();

        $this->assertNull(Db::table('browser_sessions')->value('replay_finalized_at'));
        $this->assertGreaterThan(0, Db::table('browser_replay_chunks')->count());
    }

    public function test_sampled_sessions_are_never_trimmed(): void
    {
        $this->record(120);
        $this->sessionEndedMinutesAgo();

        app(ReplayTrimmer::class)->run();

        $this->assertGreaterThan(0, Db::table('browser_replay_chunks')->count());
        $this->assertTrue((bool) Db::table('browser_sessions')->value('has_replay'));
    }

    public function test_the_alerts_command_runs_the_trimmer(): void
    {
        $this->errorsMode();
        $this->record(60);
        $this->sessionEndedMinutesAgo();

        $this->artisan('laracheck:alerts')->assertSuccessful();

        $this->assertSame(0, Db::table('browser_replay_chunks')->count());
    }

    public function test_settings_validate_the_window(): void
    {
        $this->actingAs($this->admin())->post('/laracheck/settings/replay', ['replay_mode' => 'nope', 'replay_before' => -1, 'replay_after' => 9999])
            ->assertSessionHasErrors(['replay_mode', 'replay_before', 'replay_after']);
    }
}
