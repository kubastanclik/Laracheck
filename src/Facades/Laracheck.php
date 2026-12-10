<?php

namespace Phpguard\Laracheck\Facades;

use Illuminate\Support\Facades\Facade;
use Phpguard\Laracheck\Recorder;
use Phpguard\Laracheck\Storage\InMemoryStorage;

/**
 * @method static void captureException(\Throwable $e, array $context = [], bool $handled = true)
 * @method static void addBreadcrumb(string $type, string $message, array $data = [])
 * @method static void setUser(?array $user)
 * @method static void startTrace(?bool $sampled = null, bool $active = true)
 * @method static string traceId()
 * @method static void flush()
 *
 * @see Recorder
 */
class Laracheck extends Facade
{
    /** Keep recorded events in memory instead of the database; returns the store so tests can assert on it. */
    public static function fake(): InMemoryStorage
    {
        $storage = new InMemoryStorage;
        static::getFacadeRoot()->setStorage($storage);

        return $storage;
    }

    protected static function getFacadeAccessor(): string
    {
        return Recorder::class;
    }
}
