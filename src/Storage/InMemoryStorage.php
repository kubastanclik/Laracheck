<?php

namespace Phpguard\Laracheck\Storage;

/**
 * Collects batches instead of writing them. Use Laracheck::fake() in your own tests.
 */
class InMemoryStorage implements Storage
{
    /** @var array<int, array> */
    public array $batches = [];

    public function store(array $batch): void
    {
        $this->batches[] = $batch;
    }

    /** All stored events, optionally only of one type. */
    public function events(?string $type = null): array
    {
        $events = array_merge([], ...array_map(fn ($b) => $b['events'], $this->batches));

        return array_values($type ? array_filter($events, fn ($e) => $e['type'] === $type) : $events);
    }
}
