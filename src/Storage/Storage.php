<?php

namespace Phpguard\Laracheck\Storage;

interface Storage
{
    /** Persist one batch: ['environment', 'release', 'server', 'events' => [...]]. */
    public function store(array $batch): void;
}
