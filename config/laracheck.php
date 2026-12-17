<?php

return [
    // null = on everywhere except in your test suite (phpunit/pest). Set true/false to force.
    'enabled' => env('LARACHECK_ENABLED'),

    // Dashboard URL: https://your-app.test/{path}
    'path' => env('LARACHECK_PATH', 'laracheck'),

    'domain' => env('LARACHECK_DOMAIN'),

    // Dashboard defaults; everyone can change both for their own browser under Settings.
    'locale' => env('LARACHECK_LOCALE', 'en'), // en | pl (also used for alert e-mails)
    'theme' => env('LARACHECK_THEME', 'system'), // system | light | dark

    // Route middleware for the dashboard. 'web' gives sessions, CSRF and the logged-in user.
    'middleware' => ['web'],

    /*
     * Who can open the dashboard:
     *  - in the "local" environment: everyone;
     *  - logged-in users whose e-mail is listed here (comma separated in .env);
     *  - anyone your Gate::define('viewLaracheck', fn ($user) => ...) allows.
     */
    'allowed_emails' => array_values(array_filter(array_map('trim', explode(',', (string) env('LARACHECK_ALLOWED_EMAILS', ''))))),

    // Database connection for the laracheck_* tables. null = your app's default connection.
    'connection' => env('LARACHECK_DB_CONNECTION'),

    // Raw events (requests, queries, jobs...) older than this are deleted daily. Issues are kept.
    'retention_days' => (int) env('LARACHECK_RETENTION_DAYS', 14),

    // Register laracheck:alerts (every minute) and laracheck:prune (daily) in your scheduler.
    'schedule' => true,

    'environment' => env('LARACHECK_ENVIRONMENT', env('APP_ENV', 'production')),

    // e.g. git SHA or tag; shown on issues so you see in which release an error appeared.
    'release' => env('LARACHECK_RELEASE'),

    'server' => env('LARACHECK_SERVER_NAME', gethostname() ?: null),

    // Fraction (0.0–1.0) of requests/jobs whose performance data (request, queries, HTTP calls) is stored.
    // Exceptions, failed jobs and failed scheduled tasks are always stored.
    'sample_rate' => (float) env('LARACHECK_SAMPLE_RATE', 1.0),

    // Request paths (fnmatch patterns, without leading slash) that are never recorded.
    // The dashboard itself ({path}*) is always ignored.
    'ignore_paths' => ['up', 'telescope*', 'horizon*', 'pulse*', '_debugbar*', 'livewire/livewire.js*'],

    // Exception classes never stored (in addition to Laravel's own dontReport list).
    'ignore_exceptions' => [],

    // Which properties of the authenticated user are attached to errors.
    'user_fields' => ['id', 'email'],

    'capture_request_body' => (bool) env('LARACHECK_CAPTURE_BODY', false),

    'redact_headers' => ['authorization', 'cookie', 'set-cookie', 'x-csrf-token', 'x-xsrf-token', 'php-auth-pw', 'x-api-key', 'proxy-authorization'],

    'redact_fields' => ['password', 'password_confirmation', 'current_password', 'token', '_token', 'secret', 'api_key', 'apikey',
        'access_token', 'refresh_token', 'client_secret', 'credit_card', 'card_number', 'cvv', 'cvc', 'iban', 'pin'],

    // Code under these paths (minus vendor/) counts as "your code" in stack traces and query locations.
    'in_app_paths' => [base_path()],

    'breadcrumbs' => 30,

    // The same SQL repeated this many times in one request/job is flagged as N+1.
    'n_plus_one_threshold' => 5,

    // A single query taking at least this long (ms) is listed under "Slow queries".
    'slow_query_ms' => (float) env('LARACHECK_SLOW_QUERY_MS', 100),

    // Per request/job caps so a runaway loop can't produce megabytes of data.
    'max_queries_per_trace' => 500,
    'max_buffered_events' => 1000,

    /*
     * Browser SDK: JavaScript errors and session replays from your users' browsers, linked to the
     * server requests and exceptions of the same session. The script is added to every HTML page
     * of your app (inject) or wherever you put the @laracheckBrowser Blade directive.
     */
    'browser' => [
        'enabled' => (bool) env('LARACHECK_BROWSER', true),
        'inject' => (bool) env('LARACHECK_BROWSER_INJECT', true),

        'replay' => [
            // Fraction of sessions recorded from start to end.
            'session_sample_rate' => (float) env('LARACHECK_REPLAY_SAMPLE_RATE', 0.1),
            // Fraction of the other sessions where the last minute before a JavaScript error is kept
            // (recorded in memory only, sent only when an error happens). 0 disables recording on error.
            'error_sample_rate' => (float) env('LARACHECK_REPLAY_ERROR_SAMPLE_RATE', 1.0),
            // Privacy: what typed into inputs is never recorded. Add data-laracheck-mask to an element to
            // hide its text, data-laracheck-block to leave it out of recordings completely.
            'mask_all_inputs' => true,
            'mask_all_text' => (bool) env('LARACHECK_REPLAY_MASK_TEXT', false),
        ],

        // Ingest requests per minute from one IP address, and the largest accepted payload (decompressed).
        'rate_limit' => (int) env('LARACHECK_BROWSER_RATE_LIMIT', 300),
        'max_payload_kb' => (int) env('LARACHECK_BROWSER_MAX_PAYLOAD_KB', 5120),

        // Error messages (substrings) never stored: browser-extension and cross-origin noise.
        'ignore_errors' => ['Script error.', 'ResizeObserver loop', 'Non-Error promise rejection captured'],
    ],
];
