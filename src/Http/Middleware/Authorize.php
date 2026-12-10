<?php

namespace Phpguard\Laracheck\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * Dashboard access: local environment, users from laracheck.allowed_emails, or Gate "viewLaracheck".
 */
class Authorize
{
    public function handle(Request $request, Closure $next)
    {
        if (self::allows($request)) {
            return $next($request);
        }

        if (! $request->user() && Route::has('login')) {
            return redirect()->guest(route('login'));
        }

        abort(403, 'Brak dostępu do laracheck. Dodaj swój e-mail do LARACHECK_ALLOWED_EMAILS albo zdefiniuj Gate "viewLaracheck".');
    }

    public static function allows(Request $request): bool
    {
        if (app()->environment('local')) {
            return true;
        }

        $user = $request->user();
        $email = $user ? strtolower((string) ($user->email ?? '')) : '';
        if ($email !== '' && in_array($email, array_map('strtolower', (array) config('laracheck.allowed_emails', [])), true)) {
            return true;
        }

        return Gate::has('viewLaracheck') && Gate::forUser($user)->allows('viewLaracheck');
    }
}
