<?php

namespace Phpguard\Laracheck\Security;

use Illuminate\Http\Request;
use Phpguard\Laracheck\Support\I18n;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Settings of the app itself that make attacks easier (OWASP A02:2025 Security Misconfiguration), and the
 * security headers seen on one of its real HTML responses.
 */
class ConfigChecks
{
    public const HEADERS_KEY = 'laracheck:security:headers';

    /** Seconds between two looks at a response's headers (per process, and across processes via the cache). */
    private const OBSERVE_EVERY = 600;

    private static float $observedAt = 0.0;

    /** @return list<array{ok: ?bool, severity: string, title: string, hint: string}> ok null: not known yet */
    public static function run(): array
    {
        $production = app()->environment('production');
        $https = str_starts_with((string) config('app.url'), 'https://');
        $sameSite = strtolower((string) config('session.same_site'));
        $headers = self::observedHeaders();
        $header = fn (string $key) => $headers === null ? null : (bool) ($headers[$key] ?? false);
        $logLevel = config('logging.channels.'.config('logging.default').'.level');
        $debugbar = class_exists('Barryvdh\Debugbar\ServiceProvider')
            && (config('debugbar.enabled') ?? config('app.debug'));

        return [
            [
                'ok' => ! ($production && config('app.debug')),
                'severity' => 'critical',
                'title' => I18n::t('Debug mode is off in production'),
                'hint' => I18n::t('APP_DEBUG=true shows stack traces, queries and environment variables to every visitor.'),
            ],
            [
                'ok' => ! ($production && $debugbar),
                'severity' => 'critical',
                'title' => I18n::t('Debugbar is off in production'),
                'hint' => I18n::t('Laravel Debugbar shows queries, session data and request details to anyone. Set DEBUGBAR_ENABLED=false.'),
            ],
            [
                'ok' => filled(config('app.key')),
                'severity' => 'critical',
                'title' => I18n::t('APP_KEY is set'),
                'hint' => I18n::t('Without it sessions and encrypted values are not protected. Run php artisan key:generate.'),
            ],
            [
                'ok' => ! $production || $https,
                'severity' => 'medium',
                'title' => I18n::t('APP_URL uses HTTPS in production'),
                'hint' => I18n::t('Links, redirects and password reset e-mails built from an http:// APP_URL send users over plain HTTP.'),
            ],
            [
                'ok' => ! $https || (bool) config('session.secure'),
                'severity' => 'medium',
                'title' => I18n::t('Session cookie is sent over HTTPS only'),
                'hint' => I18n::t('SESSION_SECURE_COOKIE=true keeps the session cookie off plain HTTP connections.'),
            ],
            [
                'ok' => config('session.http_only', true) !== false,
                'severity' => 'medium',
                'title' => I18n::t('Session cookie is hidden from JavaScript'),
                'hint' => I18n::t('session.http_only=false lets any injected script steal the session.'),
            ],
            [
                'ok' => $sameSite !== '' && $sameSite !== 'none',
                'severity' => 'low',
                'title' => I18n::t('Session cookie has SameSite=lax or strict'),
                'hint' => I18n::t('SESSION_SAME_SITE=lax is a second line of defence against CSRF.'),
            ],
            [
                'ok' => ! (in_array('*', (array) config('cors.allowed_origins', []), true) && config('cors.supports_credentials')),
                'severity' => 'high',
                'title' => I18n::t('CORS does not allow every origin with credentials'),
                'hint' => I18n::t('allowed_origins=* together with supports_credentials=true lets any website make logged-in requests and read the answers.'),
            ],
            [
                'ok' => config('hashing.driver', 'bcrypt') !== 'bcrypt' || (int) config('hashing.bcrypt.rounds', 12) >= 10,
                'severity' => 'medium',
                'title' => I18n::t('Passwords are hashed with at least 10 bcrypt rounds'),
                'hint' => I18n::t('Fewer rounds make leaked password hashes cheap to crack. BCRYPT_ROUNDS=12 is Laravel\'s default.'),
            ],
            [
                'ok' => ! ($production && $logLevel === 'debug'),
                'severity' => 'low',
                'title' => I18n::t('Logs are not at debug level in production'),
                'hint' => I18n::t('LOG_LEVEL=debug writes request details and personal data into the logs. Use info or warning.'),
            ],
            [
                'ok' => $header('frame'),
                'severity' => 'medium',
                'title' => I18n::t('Pages cannot be framed by other sites'),
                'hint' => I18n::t('No X-Frame-Options or CSP frame-ancestors on HTML responses: clickjacking is possible (ignore if your web server adds the header).'),
            ],
            [
                'ok' => $header('nosniff'),
                'severity' => 'low',
                'title' => I18n::t('X-Content-Type-Options: nosniff is sent'),
                'hint' => I18n::t('Without it browsers may run an uploaded file as a script (ignore if your web server adds the header).'),
            ],
            [
                'ok' => $headers === null ? null : (! ($headers['https'] ?? false) || ($headers['hsts'] ?? false)),
                'severity' => 'low',
                'title' => I18n::t('HTTPS is enforced with HSTS'),
                'hint' => I18n::t('No Strict-Transport-Security header: the first visit can be downgraded to HTTP (ignore if your web server adds the header).'),
            ],
            [
                'ok' => $header('csp'),
                'severity' => 'low',
                'title' => I18n::t('A Content Security Policy is set'),
                'hint' => I18n::t('A CSP limits what an injected script can do. Without one, any XSS runs with full rights.'),
            ],
        ];
    }

    /** Called for every recorded response; every 10 minutes it notes which security headers an HTML page had. */
    public static function observe(Request $request, mixed $response): void
    {
        try {
            if (! $response instanceof Response || ! $response->isSuccessful() || microtime(true) - self::$observedAt < self::OBSERVE_EVERY
                || ! str_contains(strtolower((string) $response->headers->get('Content-Type')), 'text/html')) {
                return;
            }

            self::$observedAt = microtime(true);
            $cache = app('cache')->store();
            if (! $cache->add(self::HEADERS_KEY.':lock', 1, self::OBSERVE_EVERY)) {
                return;
            }

            $headers = $response->headers;
            $csp = strtolower((string) $headers->get('Content-Security-Policy'));
            $cache->forever(self::HEADERS_KEY, [
                'url' => $request->url(),
                'checked_at' => now()->toIso8601String(),
                'https' => $request->isSecure(),
                'frame' => $headers->has('X-Frame-Options') || str_contains($csp, 'frame-ancestors'),
                'nosniff' => strtolower((string) $headers->get('X-Content-Type-Options')) === 'nosniff',
                'hsts' => $headers->has('Strict-Transport-Security'),
                'csp' => $csp !== '',
            ]);
        } catch (Throwable) {
            // never let monitoring break the application
        }
    }

    /** @return array<string, mixed>|null null: no HTML response seen yet */
    public static function observedHeaders(): ?array
    {
        try {
            $value = app('cache')->store()->get(self::HEADERS_KEY);

            return is_array($value) ? $value : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** For tests and Octane: look at the next HTML response again. */
    public static function reset(): void
    {
        self::$observedAt = 0.0;
    }
}
