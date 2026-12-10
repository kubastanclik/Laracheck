<?php

return [
    // null = on everywhere except in your test suite (phpunit/pest). Set true/false to force.
    'enabled' => env('LARACHECK_ENABLED'),

    // Dashboard URL: https://your-app.test/{path}
    'path' => env('LARACHECK_PATH', 'laracheck'),

    'domain' => env('LARACHECK_DOMAIN'),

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

    // Per request/job caps so a runaway loop can't produce megabytes of data.
    'max_queries_per_trace' => 500,
    'max_buffered_events' => 1000,
];
