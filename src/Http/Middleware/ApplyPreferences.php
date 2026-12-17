<?php

namespace Phpguard\Laracheck\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Phpguard\Laracheck\Support\I18n;
use Phpguard\Laracheck\Support\Preferences;

/** Language and theme for this dashboard request (Settings, stored in a cookie). */
class ApplyPreferences
{
    public function handle(Request $request, Closure $next)
    {
        $preferences = Preferences::fromRequest($request);
        app()->instance(Preferences::class, $preferences);
        I18n::setLocale($preferences->locale);

        try {
            return $next($request);
        } finally {
            I18n::reset(); // long-running servers: the next request starts from the configured default
        }
    }
}
