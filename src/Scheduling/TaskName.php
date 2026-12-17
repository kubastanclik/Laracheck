<?php

namespace Phpguard\Laracheck\Scheduling;

use Illuminate\Console\Scheduling\Event;

class TaskName
{
    /** "'/usr/bin/php8.4' 'artisan' reports:daily" → "php artisan reports:daily" */
    public static function of(Event $task): string
    {
        $summary = (string) $task->getSummaryForDisplay();
        $summary = preg_replace("/^.*?'?[^'\\s]*php[^'\\s]*'?\\s+'?artisan'?\\s+/", 'php artisan ', $summary);

        return mb_substr(preg_replace('/\\s*>\\s*.+$/', '', $summary), 0, 255);
    }

    public static function isOwn(string $name): bool
    {
        return str_contains($name, 'laracheck:');
    }
}
