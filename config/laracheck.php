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

    // "Open in editor" links on stack frames and query locations (each developer can change both in Settings):
    // phpstorm, idea, vscode, cursor, windsurf, zed, sublime, nova. The path is where the project lives on
    // the developer's computer (null: same as on the server).
    'editor' => env('LARACHECK_EDITOR'),
    'editor_path' => env('LARACHECK_EDITOR_PATH'),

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

    // Log messages (Log::warning(...) etc.) from this level up are stored and searchable, linked to the
    // request or job that wrote them. Warnings and worse are kept even for requests not sampled.
    'logs' => [
        'enabled' => (bool) env('LARACHECK_LOGS', true),
        'level' => env('LARACHECK_LOG_LEVEL', 'info'), // debug, info, notice, warning, error, critical, alert, emergency
    ],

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

    // Weekly summary by e-mail (Mondays 08:00): errors, new issues, regressions, slow endpoints, failed jobs and
    // cron, compared with the week before. Comma separated addresses; empty = no digest.
    'digest' => [
        'emails' => array_values(array_filter(array_map('trim', explode(',', (string) env('LARACHECK_DIGEST_EMAILS', ''))))),
        'day' => (int) env('LARACHECK_DIGEST_DAY', 1), // 0 = Sunday, 1 = Monday...
        'time' => env('LARACHECK_DIGEST_TIME', '08:00'),
    ],

    // "Create GitHub issue" on every issue page (owner/repo). The user submits the prefilled form, no token needed.
    'github_repository' => env('LARACHECK_GITHUB_REPO'),

    // New laracheck versions: checked twice a day (only the package name is sent) and announced in the
    // dashboard. Versions from Packagist, release notes from this GitHub repository.
    'updates' => [
        'check' => (bool) env('LARACHECK_UPDATE_CHECK', true),
        'repository' => 'kubastanclik/Laracheck',
        'composer' => env('LARACHECK_COMPOSER', 'composer'), // used by php artisan laracheck:update
    ],

    /*
     * "Suspicious activity" (beta): requests whose URL carries an attack payload (SQL injection, XSS, path
     * traversal...) or comes from a known scanner, responses with the statuses below, failed logins and
     * lockouts (Laravel's Auth events). Recorded for every request, whatever the sample rate. The IP address
     * comes from $request->ip(): behind a load balancer or Cloudflare, configure trusted proxies.
     */
    'security' => [
        'enabled' => (bool) env('LARACHECK_SECURITY', true),
        'statuses' => [401, 403, 404, 419, 429],
        // Your own uptime monitor or the scanner you run on purpose.
        'ignore_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('LARACHECK_SECURITY_IGNORE_IPS', ''))))),
        // Outgoing HTTP calls to localhost and private networks are listed as possible SSRF (low severity).
        // Turn off when the app talks to internal services on purpose. Cloud metadata endpoints are always listed.
        'flag_internal_hosts' => true,
        // Requests without a User-Agent or from curl, python-requests, Go, headless Chrome... are recorded
        // (outside api/*) and listed when one IP sends many. Turn off when scripts and integrations call your web routes.
        'detect_automation' => (bool) env('LARACHECK_SECURITY_AUTOMATION', true),
        // Hosts besides APP_URL's that X-Forwarded-Host may name (multi-domain apps), for "Host header poisoning".
        'allowed_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('LARACHECK_SECURITY_ALLOWED_HOSTS', ''))))),
        // How many events, within the selected period, make a finding. Thresholds read from recorded requests
        // (requests_per_minute, distinct_objects, server_errors) are scaled down with sample_rate.
        'thresholds' => [
            'failed_logins' => 10,              // per IP: password brute force
            'accounts_per_ip' => 5,             // per IP: credential stuffing
            'failed_logins_per_account' => 10,  // per account: targeted account
            'takeover_failures' => 5,           // failed logins from an IP before its successful one: account takeover
            'otp_failures' => 5,                // wrong 2FA codes per IP or account (Laravel Fortify)
            'registrations_per_ip' => 5,
            'reset_requests' => 5,              // password reset links per IP or account
            'ips_per_account' => 10,            // IP addresses one user made requests from within 24 hours
            'not_found' => 30,                  // 404s per IP: forced browsing
            'forbidden' => 10,                  // 401/403s per IP
            'csrf' => 10,                       // 419s per IP
            'rate_limited' => 20,               // 429s per IP
            'automation' => 100,                // requests from scripted clients per IP
            'requests_per_minute' => 300,       // per IP, last 24 hours: request flood
            'distinct_objects' => 200,          // different URLs of one route per IP: object enumeration
            'server_errors' => 20,              // 5xx per IP: fuzzing
            'card_declines' => 10,              // 4xx answers from a payment provider
            'sms_calls' => 50,                  // calls to an SMS gateway, and 3x the previous period
            'mails' => 100,                     // sends of one mail/notification, and 3x the previous period
        ],
    ],

    /*
     * "WebSockets" (beta): every event the app broadcasts (Reverb, Pusher, Ably...) with its channels, time
     * and payload size, and the WebSocket connections the browser SDK sees on your pages: when they opened
     * and closed, close codes, message counts and sizes. Never the content of a payload or a message, and
     * WebSocket URLs are stored without their query string (it may carry an app key).
     */
    'websockets' => [
        'enabled' => (bool) env('LARACHECK_WEBSOCKETS', true),
    ],

    /*
     * "Migrations" (beta): every php artisan migrate, rollback, fresh, refresh and reset (and migrations
     * run from code), with each migration's time, its SQL (values replaced by ?) and the error that stopped
     * it. Also lists migrations that were deployed but never run. Kept for a year at least.
     */
    'migrations' => [
        'enabled' => (bool) env('LARACHECK_MIGRATIONS', true),
        // A migration running at least this long (ms) is listed as slow: on MySQL it may lock its table meanwhile.
        'slow_ms' => (int) env('LARACHECK_MIGRATIONS_SLOW_MS', 10000),
    ],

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
            // sampled: session_sample_rate of sessions in full, error_sample_rate keep the last minute before a JS error.
            // errors: every session is recorded; when it ends, the recording is deleted if nothing went wrong,
            // otherwise only error_window_before seconds before to error_window_after seconds after each error
            // (JavaScript errors and PHP exceptions of the session's requests) are kept. Also set in Settings.
            'mode' => env('LARACHECK_REPLAY_MODE', 'sampled'),
            'error_window_before' => (int) env('LARACHECK_REPLAY_ERROR_BEFORE', 30),
            'error_window_after' => (int) env('LARACHECK_REPLAY_ERROR_AFTER', 15),
            // A session's recording stops at this size (uncompressed JSON): a tab left open for hours
            // must not fill the database, and the dashboard has to load the whole recording to play it.
            'max_session_mb' => (float) env('LARACHECK_REPLAY_MAX_SESSION_MB', 25),
            // Where recordings are kept: "database" (in laracheck's tables, works everywhere) or the name of
            // a disk from config/filesystems.php, e.g. "local" or "s3": one gzipped file per chunk under
            // the path below, the database keeps only the metadata. Use a disk every server can reach
            // (s3, or a shared volume) when the app runs on more than one server or in containers.
            // Changing it later is safe: older recordings stay where they were and still play back.
            'storage' => env('LARACHECK_REPLAY_STORAGE', 'database'),
            'path' => env('LARACHECK_REPLAY_PATH', 'laracheck/replays'),
        ],

        // JavaScript stack traces mapped back to your source files with the bundler's source maps (Vite:
        // build: { sourcemap: 'hidden' }). Maps are read from public/ or from this folder (same layout as
        // public/), e.g. when your deploy moves *.map files off the web server.
        'sourcemaps' => (bool) env('LARACHECK_SOURCEMAPS', true),
        'sourcemaps_path' => env('LARACHECK_SOURCEMAPS_PATH'),

        // Ingest requests per minute from one browser session (a tab sends one every few seconds while
        // active) and from one IP address (offices and proxies put many visitors behind one address),
        // and the largest accepted payload (decompressed). Rejections are shown in the dashboard.
        'rate_limit' => (int) env('LARACHECK_BROWSER_RATE_LIMIT', 120),
        'ip_rate_limit' => (int) env('LARACHECK_BROWSER_IP_RATE_LIMIT', 5000),
        'max_payload_kb' => (int) env('LARACHECK_BROWSER_MAX_PAYLOAD_KB', 5120),

        // Error messages (substrings) never stored: browser-extension and cross-origin noise.
        'ignore_errors' => ['Script error.', 'ResizeObserver loop', 'Non-Error promise rejection captured'],
    ],
];
