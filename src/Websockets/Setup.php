<?php

namespace Phpguard\Laracheck\Websockets;

use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * What the app uses for real-time messages, read from its own configuration: no setup needed.
 */
class Setup
{
    /** Broadcast drivers that never reach a WebSocket server. */
    private const OFFLINE = ['null', 'log'];

    /**
     * @return array{connection: ?string, driver: ?string, broadcasting: bool, server: ?string, reverb: bool, auth_route: bool, channels: ?list<string>}
     */
    public static function detect(): array
    {
        $connection = config('broadcasting.default');
        $options = (array) config("broadcasting.connections.{$connection}", []);
        $driver = $options['driver'] ?? $connection;

        return [
            'connection' => is_string($connection) ? $connection : null,
            'driver' => is_string($driver) ? $driver : null,
            'broadcasting' => is_string($driver) && $driver !== '' && ! in_array($driver, self::OFFLINE, true),
            'server' => self::server((string) $driver, $options),
            'reverb' => class_exists('Laravel\Reverb\ReverbServiceProvider'),
            'auth_route' => self::hasAuthRoute(),
            'channels' => self::channels(),
        ];
    }

    /** reverb.example.com:443 for Reverb and self-hosted Pusher-compatible servers, the cluster for Pusher. */
    private static function server(string $driver, array $options): ?string
    {
        $o = (array) ($options['options'] ?? []);
        if (! empty($o['host'])) {
            return $o['host'].(! empty($o['port']) ? ':'.$o['port'] : '');
        }

        return match ($driver) {
            'pusher' => 'pusher.com'.(! empty($o['cluster']) ? ' ('.$o['cluster'].')' : ''),
            'ably' => 'ably.io',
            default => null,
        };
    }

    private static function hasAuthRoute(): bool
    {
        try {
            foreach (Route::getRoutes() as $route) {
                if (str_ends_with($route->uri(), 'broadcasting/auth')) {
                    return true;
                }
            }
        } catch (Throwable) {
            // no router
        }

        return false;
    }

    /** Channel patterns from routes/channels.php, or null when the broadcaster can't be built here. */
    private static function channels(): ?array
    {
        try {
            if (! app()->bound(\Illuminate\Contracts\Broadcasting\Factory::class)) {
                return null;
            }
            $broadcaster = app(\Illuminate\Contracts\Broadcasting\Factory::class)->connection();

            return method_exists($broadcaster, 'getChannels')
                ? array_values(array_map('strval', array_keys($broadcaster->getChannels()->all())))
                : null;
        } catch (Throwable) {
            return null; // e.g. the Pusher SDK is not installed where the dashboard runs
        }
    }
}
