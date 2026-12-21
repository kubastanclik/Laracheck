<?php

namespace Phpguard\Laracheck\Websockets;

use Closure;
use Illuminate\Broadcasting\BroadcastEvent;
use Illuminate\Support\Arr;
use Phpguard\Laracheck\Recorder;
use Throwable;

/**
 * A pipe on Laravel's command bus. Every broadcast, sent right away (ShouldBroadcastNow) or by a queue
 * worker, runs as a BroadcastEvent command through the bus: here it is timed and recorded, with its
 * event name, channels and payload size, never the payload itself.
 */
class TrackBroadcasts
{
    public function __construct(private Recorder $recorder) {}

    public function handle(mixed $command, Closure $next): mixed
    {
        if (! $command instanceof BroadcastEvent || ! config('laracheck.websockets.enabled', true)) {
            return $next($command);
        }

        $start = microtime(true);

        try {
            $result = $next($command);
            $this->record($command, $start, null);

            return $result;
        } catch (Throwable $e) {
            $this->record($command, $start, $e);

            throw $e;
        }
    }

    private function record(BroadcastEvent $command, float $start, ?Throwable $error): void
    {
        try {
            $event = $command->event;
            $name = method_exists($event, 'broadcastAs') ? $event->broadcastAs() : $event::class;
            $channels = array_map(fn ($channel) => (string) $channel, Arr::wrap($event->broadcastOn()));
            $connections = method_exists($event, 'broadcastConnections') ? array_filter((array) $event->broadcastConnections()) : [];

            $payload = (fn () => $this->getPayloadFromEvent($this->event))->call($command);
            $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);

            $this->recorder->record([
                'type' => 'broadcast',
                'event' => is_object($name) && property_exists($name, 'value') ? (string) $name->value : (string) $name,
                'connection' => implode(',', $connections) ?: config('broadcasting.default'),
                'channels' => $channels,
                'payload_bytes' => is_string($json) ? strlen($json) : null,
                'duration_ms' => round((microtime(true) - $start) * 1000, 3),
                'failed' => $error !== null,
                'error' => $error ? $error::class.': '.mb_substr($error->getMessage(), 0, 1000) : null,
                'timestamp' => $start,
            ], always: $error !== null);
        } catch (Throwable) {
            // never let monitoring break the application
        }
    }
}
