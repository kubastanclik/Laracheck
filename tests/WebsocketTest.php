<?php

namespace Phpguard\Laracheck\Tests;

use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Phpguard\Laracheck\Facades\Laracheck;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Tests\Support\Payloads;
use Phpguard\Laracheck\Websockets\CloseCodes;
use Phpguard\Laracheck\Websockets\Setup;

class WebsocketTest extends TestCase
{
    public function test_broadcasts_are_recorded_with_channels_but_never_the_payload(): void
    {
        $storage = Laracheck::fake();
        // not "log": that driver writes the payload into the app's own log by design
        config(['broadcasting.default' => 'null']);
        Route::get('/ship', function () {
            broadcast(new ParcelDispatched(5, 'secret-tracking-code'));

            return 'ok';
        });

        $this->get('/ship')->assertOk();

        $broadcast = $storage->events('broadcast')[0];
        $this->assertSame(['order.shipped', ['private-orders.5'], 'null', false], [$broadcast['event'], $broadcast['channels'], $broadcast['connection'], $broadcast['failed']]);
        $this->assertGreaterThan(10, $broadcast['payload_bytes']);
        $this->assertSame($storage->events('request')[0]['trace_id'], $broadcast['trace_id']);
        $this->assertStringNotContainsString('secret-tracking-code', json_encode($storage->batches));
    }

    public function test_failed_broadcasts_are_recorded_and_the_exception_still_reaches_the_app(): void
    {
        $storage = Laracheck::fake();
        Broadcast::extend('boom', fn () => new class extends Broadcaster
        {
            public function auth($request) {}

            public function validAuthenticationResponse($request, $result) {}

            public function broadcast(array $channels, $event, array $payload = [])
            {
                throw new BroadcastException('Reverb is down');
            }
        });
        config(['broadcasting.connections.boom' => ['driver' => 'boom'], 'broadcasting.default' => 'boom']);
        Route::get('/ship', function () {
            try {
                app(BroadcastManager::class)->queue(new ParcelDispatched(5));
            } catch (BroadcastException $e) {
                return 'caught: '.$e->getMessage();
            }

            return 'not thrown';
        });

        $this->get('/ship')->assertSee('caught: Reverb is down');

        $broadcast = $storage->events('broadcast')[0];
        $this->assertTrue($broadcast['failed']);
        $this->assertSame('Illuminate\Broadcasting\BroadcastException: Reverb is down', $broadcast['error']);
    }

    public function test_the_setup_is_read_from_the_app_configuration(): void
    {
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb' => [
            'driver' => 'reverb', 'options' => ['host' => 'ws.shop.test', 'port' => 443],
        ]]);
        $setup = Setup::detect();
        $this->assertSame(['reverb', 'reverb', true, 'ws.shop.test:443'], [$setup['connection'], $setup['driver'], $setup['broadcasting'], $setup['server']]);

        config(['broadcasting.default' => 'null']);
        $this->assertFalse(Setup::detect()['broadcasting']);
    }

    public function test_browser_connections_are_stored_and_updated_without_their_query_string(): void
    {
        $session = (string) Str::uuid();
        $socket = (string) Str::uuid();
        $now = (int) floor(microtime(true) * 1000);
        $payload = fn (array $event) => [
            'session' => ['id' => $session, 'url' => 'https://shop.test/orders', 'screen' => '1280x800', 'replay' => 'off'],
            'sent_at' => $now,
            'events' => [$event + ['type' => 'websocket', 'id' => $socket, 'url' => 'wss://ws.shop.test/app/key123?protocol=7&key=secret', 'timestamp' => $now - 60_000]],
        ];

        $this->postJson('/laracheck/ingest', $payload(['opened_at' => $now - 59_000, 'messages_in' => 3, 'bytes_in' => 300]))->assertNoContent();
        $this->postJson('/laracheck/ingest', $payload(['opened_at' => $now - 59_000, 'closed_at' => $now - 1_000, 'code' => 1006, 'clean' => false,
            'messages_in' => 10, 'messages_out' => 2, 'bytes_in' => 1200, 'bytes_out' => 80]))->assertNoContent();
        // a late report with older totals must not undo the newer ones
        $this->postJson('/laracheck/ingest', $payload(['opened_at' => $now - 59_000, 'messages_in' => 3]))->assertNoContent();

        $row = Db::table('websocket_connections')->sole();
        $this->assertSame(['ws.shop.test', 'wss://ws.shop.test/app/key123', 1006, 10, 2, 1200], [$row->host, $row->url, (int) $row->close_code,
            (int) $row->messages_in, (int) $row->messages_out, (int) $row->bytes_in]);
        $this->assertEqualsWithDelta(58_000, (float) $row->duration_ms, 5);
        $this->assertNotNull($row->closed_at);

        $this->actingAs($this->admin())->get('/laracheck/sessions/'.$session)
            ->assertOk()->assertSee('Connected to ws.shop.test')->assertSee('Disconnected from ws.shop.test · 1006')->assertSee('Connection lost');
    }

    public function test_ignores_reports_it_cannot_trust_and_can_be_switched_off(): void
    {
        $session = (string) Str::uuid();
        $send = fn (array $event) => $this->postJson('/laracheck/ingest', [
            'session' => ['id' => $session, 'url' => 'https://shop.test/', 'replay' => 'off'],
            'events' => [$event + ['type' => 'websocket', 'id' => (string) Str::uuid(), 'timestamp' => microtime(true) * 1000]],
        ])->assertNoContent();

        $send(['url' => 'https://not-a-socket.test/']);
        $send(['url' => 'wss://ws.shop.test/', 'id' => 'not-a-uuid']);
        $this->assertSame(0, Db::table('websocket_connections')->count());

        config(['laracheck.websockets.enabled' => false]);
        $send(['url' => 'wss://ws.shop.test/']);
        $this->assertSame(0, Db::table('websocket_connections')->count());
    }

    public function test_the_sdk_learns_whether_to_watch_websockets(): void
    {
        Route::get('/shop', fn () => '<!DOCTYPE html><html><head><title>Shop</title></head><body>Hi</body></html>');
        $this->get('/shop')->assertSee('data-websockets="1"', false);

        config(['laracheck.websockets.enabled' => false]);
        $this->get('/shop')->assertSee('data-websockets="0"', false);
    }

    public function test_the_page_shows_broadcasts_connections_and_close_codes(): void
    {
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb' => ['driver' => 'reverb', 'options' => ['host' => 'ws.shop.test']]]);
        $broadcast = fn (array $o = []) => $o + ['type' => 'broadcast', 'trace_id' => (string) Str::uuid(), 'timestamp' => microtime(true),
            'event' => 'order.shipped', 'connection' => 'reverb', 'channels' => ['private-orders.5'], 'payload_bytes' => 120, 'duration_ms' => 12.5, 'failed' => false];
        $this->store([$broadcast(), $broadcast(), $broadcast(['failed' => true, 'error' => 'BroadcastException: Reverb is down'])]);
        $this->store([Payloads::request(['method' => 'POST', 'route' => 'broadcasting/auth', 'status' => 403, 'url' => 'https://shop.test/broadcasting/auth'])]);

        foreach ([[1000, false], [1006, false], [null, true]] as $i => [$code, $failed]) {
            Db::table('websocket_connections')->insert([
                'session_id' => (string) Str::uuid(), 'client_id' => (string) Str::uuid(), 'host' => 'ws.shop.test', 'url' => 'wss://ws.shop.test/app/key',
                'opened_at' => $failed ? null : now()->subMinute(), 'closed_at' => now(), 'duration_ms' => $failed ? null : 60_000,
                'close_code' => $code, 'clean' => $code === 1000, 'failed' => $failed, 'messages_in' => 5, 'messages_out' => 1,
                'bytes_in' => 500, 'bytes_out' => 20, 'occurred_at' => now()->subMinute(),
            ]);
        }

        $this->actingAs($this->admin())->get('/laracheck/websockets')
            ->assertOk()
            ->assertSee('Beta')
            ->assertSee('ws.shop.test')
            ->assertSee('order.shipped')
            ->assertSee('private-orders.5')
            ->assertSee('BroadcastException: Reverb is down')
            ->assertSee('Denied (403)')
            ->assertSee('Connection lost')
            ->assertSee('Never connected')
            ->assertSeeInOrder(['Abnormal disconnects', '2']);
    }

    public function test_without_broadcasting_the_page_explains_how_to_start(): void
    {
        config(['broadcasting.default' => 'null']);

        $this->actingAs($this->admin())->get('/laracheck/websockets')
            ->assertOk()->assertSee('This app does not broadcast');
        $this->actingAs($this->admin())->get('/laracheck')->assertSee('WebSockets');
    }

    public function test_close_codes_have_readable_reasons(): void
    {
        $this->assertSame('Page left', CloseCodes::label(1001));
        $this->assertSame('Over the connection quota', CloseCodes::label(4004));
        $this->assertSame('Server asked to reconnect', CloseCodes::label(4299));
        $this->assertFalse(CloseCodes::isAbnormal(1000, false));
        $this->assertTrue(CloseCodes::isAbnormal(1006, false));
        $this->assertTrue(CloseCodes::isAbnormal(null, true));
    }

    public function test_old_broadcasts_and_connections_are_pruned(): void
    {
        $this->store([['type' => 'broadcast', 'trace_id' => (string) Str::uuid(), 'timestamp' => now()->subDays(30)->getTimestamp(), 'event' => 'old'],
            ['type' => 'broadcast', 'trace_id' => (string) Str::uuid(), 'timestamp' => microtime(true), 'event' => 'new']]);

        $this->artisan('laracheck:prune')->assertSuccessful();

        $this->assertSame(['new'], Db::table('broadcasts')->pluck('event')->all());
    }
}

class ParcelDispatched implements ShouldBroadcastNow
{
    public function __construct(public int $orderId, public string $trackingCode = 'abc') {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('orders.'.$this->orderId)];
    }

    public function broadcastAs(): string
    {
        return 'order.shipped';
    }
}
