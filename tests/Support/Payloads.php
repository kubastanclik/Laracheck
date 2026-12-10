<?php

namespace Phpguard\Laracheck\Tests\Support;

use Illuminate\Support\Str;

/**
 * Builders for payloads in the shape the recorder hands to storage.
 */
class Payloads
{
    public static function batch(array $events, array $overrides = []): array
    {
        return array_merge([
            'environment' => 'production',
            'release' => 'v1.0.0',
            'server' => 'web-1',
            'events' => $events,
        ], $overrides);
    }

    public static function exception(array $overrides = []): array
    {
        return array_replace_recursive([
            'type' => 'exception',
            'trace_id' => (string) Str::uuid(),
            'timestamp' => (float) now()->format('U.u'),
            'level' => 'error',
            'handled' => false,
            'exception' => [
                'class' => 'RuntimeException',
                'message' => 'Order 123 could not be processed',
                'code' => 0,
                'file' => '/var/www/app/Services/OrderService.php',
                'line' => 42,
                'frames' => [
                    [
                        'file' => '/var/www/app/Services/OrderService.php',
                        'line' => 42,
                        'function' => 'process',
                        'class' => 'App\\Services\\OrderService',
                        'in_app' => true,
                        'context' => ['41' => '    $x = 1;', '42' => '    throw new RuntimeException();', '43' => '}'],
                    ],
                    [
                        'file' => '/var/www/vendor/laravel/framework/src/Illuminate/Routing/Controller.php',
                        'line' => 54,
                        'function' => 'callAction',
                        'class' => 'Illuminate\\Routing\\Controller',
                        'in_app' => false,
                    ],
                ],
            ],
            'request' => ['method' => 'POST', 'url' => 'https://shop.test/orders', 'route' => 'orders.store'],
            'user' => ['id' => '7', 'email' => 'jane@example.com'],
            'breadcrumbs' => [],
            'context' => [],
            'tags' => [],
        ], $overrides);
    }

    public static function request(array $overrides = []): array
    {
        return array_merge([
            'type' => 'request',
            'trace_id' => (string) Str::uuid(),
            'timestamp' => (float) now()->format('U.u'),
            'method' => 'GET',
            'route' => 'users/{user}',
            'url' => 'https://shop.test/users/1',
            'status' => 200,
            'duration_ms' => 120.5,
            'memory_peak' => 12_000_000,
            'user_id' => '7',
            'ip' => '127.0.0.1',
            'query_count' => 2,
            'query_ms' => 3.4,
            'cache_hits' => 1,
            'cache_misses' => 0,
        ], $overrides);
    }

    public static function query(array $overrides = []): array
    {
        return array_merge([
            'type' => 'query',
            'trace_id' => (string) Str::uuid(),
            'timestamp' => (float) now()->format('U.u'),
            'sql' => 'select * from "users" where "id" = ?',
            'connection' => 'pgsql',
            'duration_ms' => 1.7,
            'location' => 'app/Http/Controllers/UserController.php:21',
        ], $overrides);
    }

    public static function outgoingRequest(array $overrides = []): array
    {
        return array_merge([
            'type' => 'outgoing_request',
            'trace_id' => (string) Str::uuid(),
            'timestamp' => (float) now()->format('U.u'),
            'method' => 'POST',
            'url' => 'https://api.stripe.com/v1/charges',
            'status' => 200,
            'duration_ms' => 340.0,
            'failed' => false,
        ], $overrides);
    }

    public static function job(array $overrides = []): array
    {
        return array_merge([
            'type' => 'job',
            'trace_id' => (string) Str::uuid(),
            'timestamp' => (float) now()->format('U.u'),
            'job' => 'App\\Jobs\\SendInvoice',
            'queue' => 'default',
            'connection' => 'redis',
            'status' => 'processed',
            'attempt' => 1,
            'duration_ms' => 80.0,
            'exception' => null,
        ], $overrides);
    }

    public static function scheduledTask(array $overrides = []): array
    {
        return array_merge([
            'type' => 'scheduled_task',
            'trace_id' => (string) Str::uuid(),
            'timestamp' => (float) now()->format('U.u'),
            'task' => 'php artisan reports:daily',
            'expression' => '0 6 * * *',
            'status' => 'finished',
            'exit_code' => 0,
            'duration_ms' => 1500.0,
        ], $overrides);
    }

    public static function notification(array $overrides = []): array
    {
        return array_merge([
            'type' => 'notification',
            'trace_id' => (string) Str::uuid(),
            'timestamp' => (float) now()->format('U.u'),
            'kind' => 'mail',
            'name' => 'App\\Mail\\InvoiceMail',
            'channel' => 'mail',
            'failed' => false,
        ], $overrides);
    }
}
