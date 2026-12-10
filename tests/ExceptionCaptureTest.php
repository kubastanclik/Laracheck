<?php

namespace Phpguard\Laracheck\Tests;

use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Phpguard\Laracheck\Facades\Laracheck;
use Phpguard\Laracheck\Storage\InMemoryStorage;
use RuntimeException;

class ExceptionCaptureTest extends TestCase
{
    private InMemoryStorage $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->storage = Laracheck::fake();
    }

    public function test_reported_exceptions_are_sent_with_in_app_frames_and_code(): void
    {
        try {
            (new OrderService)->process(42);
        } catch (RuntimeException $e) {
            report($e);
        }
        Laracheck::flush();

        $event = $this->storage->events('exception')[0];
        $this->assertSame('RuntimeException', $event['exception']['class']);
        $this->assertSame('Order 42 could not be processed', $event['exception']['message']);

        $top = $event['exception']['frames'][0];
        $this->assertTrue($top['in_app']);
        $this->assertSame('process', $top['function']);
        $this->assertSame(OrderService::class, $top['class']);
        $this->assertSame('Fixtures.php', $top['file']);
        $this->assertStringContainsString('could not be processed', $top['context'][$top['line']]);

        $batch = $this->storage->batches[0];
        $this->assertSame('v2.0.0', $batch['release']);
        $this->assertSame('testing', $batch['environment']);
    }

    public function test_exceptions_laravel_does_not_report_are_not_sent(): void
    {
        report(ValidationException::withMessages(['email' => 'bad']));
        Laracheck::flush();

        $this->assertSame([], $this->storage->events('exception'));
    }

    public function test_uncaught_http_exception_includes_redacted_request_and_user(): void
    {
        Route::post('/orders', fn () => (new OrderService)->process(7))->name('orders.store');
        $user = new User;
        $user->forceFill(['id' => 5, 'email' => 'jane@example.com']);

        $this->actingAs($user)->withHeaders(['Authorization' => 'Bearer secret-token', 'X-Trace' => 'abc'])
            ->post('/orders?api_key=hidden&page=2', ['password' => 'p4ss', 'qty' => 3]);

        $event = $this->storage->events('exception')[0];
        $this->assertSame('POST', $event['request']['method']);
        $this->assertStringContainsString('page=2', $event['request']['url']);
        $this->assertStringNotContainsString('hidden', $event['request']['url']);
        $this->assertSame('[redacted]', $event['request']['headers']['authorization']);
        $this->assertSame('abc', $event['request']['headers']['x-trace']);
        $this->assertSame(['id' => '5', 'email' => 'jane@example.com'], $event['user']);

        $request = $this->storage->events('request')[0];
        $this->assertSame(500, $request['status']);
        $this->assertSame($request['trace_id'], $event['trace_id']);
    }

    public function test_manual_capture_with_context_and_breadcrumbs(): void
    {
        Laracheck::addBreadcrumb('checkout', 'Cart validated');
        Laracheck::captureException(new RuntimeException('Handled'), ['cart_id' => 99]);
        Laracheck::flush();

        $event = $this->storage->events('exception')[0];
        $this->assertTrue($event['handled']);
        $this->assertSame(['cart_id' => 99], $event['context']);
        $this->assertSame('Cart validated', collect($event['breadcrumbs'])->firstWhere('type', 'checkout')['message']);
    }

    public function test_previous_exceptions_are_included(): void
    {
        Laracheck::captureException(new RuntimeException('Outer', 0, new \LogicException('Root cause')));
        Laracheck::flush();

        $event = $this->storage->events('exception')[0];
        $this->assertSame('LogicException', $event['exception']['previous'][0]['class']);
        $this->assertSame('Root cause', $event['exception']['previous'][0]['message']);
    }

    public function test_the_same_exception_reported_twice_is_sent_once(): void
    {
        // Laravel's queue worker and scheduler can both report one failure.
        $e = new RuntimeException('Inventory API timed out');
        report($e);
        report($e);
        report(new RuntimeException('Inventory API timed out'));
        Laracheck::flush();

        $this->assertCount(2, $this->storage->events('exception'));
    }

    public function test_nothing_is_sent_when_disabled(): void
    {
        config(['laracheck.enabled' => false]);

        report(new RuntimeException('x'));
        Laracheck::flush();

        $this->assertSame([], $this->storage->batches);
    }
}
