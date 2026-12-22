# laracheck

[![Latest version](https://img.shields.io/packagist/v/kubastanclik/laracheck.svg)](https://packagist.org/packages/kubastanclik/laracheck)
[![Tests](https://github.com/kubastanclik/Laracheck/actions/workflows/tests.yml/badge.svg)](https://github.com/kubastanclik/Laracheck/actions/workflows/tests.yml)
[![PHP](https://img.shields.io/packagist/dependency-v/kubastanclik/laracheck/php.svg)](https://packagist.org/packages/kubastanclik/laracheck)
[![License: MIT](https://img.shields.io/packagist/l/kubastanclik/laracheck.svg)](LICENSE)

Error tracking and performance monitoring that installs **inside your Laravel app**. It covers what Sentry and Laravel Nightwatch give you, without a separate server, accounts or API keys. The dashboard lives at `https://your-app.com/laracheck` and the data goes into the database your app already uses.

## Installation

```bash
composer require kubastanclik/laracheck
php artisan laracheck:install     # creates the laracheck_* tables and prints the dashboard URL
```

Requires PHP 8.2+ and Laravel 11, 12 or 13, on MySQL, MariaDB, PostgreSQL or SQLite.

That's it. Locally (`APP_ENV=local`) the dashboard is open right away. If you skip `laracheck:install`, the dashboard offers to create the tables with one click.

**Access in production:** pick one of these.

```dotenv
# .env: logged-in users with these e-mail addresses
LARACHECK_ALLOWED_EMAILS=you@company.com,teammate@company.com
```

```php
// or in AppServiceProvider::boot()
Gate::define('viewLaracheck', fn ($user) => $user->is_admin);
```

Guests are sent to your app's login page (when a `login` route exists). Everyone else gets a 403.

**Scheduler:** laracheck adds two tasks to your app's scheduler: `laracheck:alerts` (every minute) and `laracheck:prune` (daily). They run as long as the server has the usual cron entry `* * * * * php artisan schedule:run`. Without cron, alerts for new issues and regressions still work, because they are sent right away.

Check that it works: `php artisan laracheck:test` stores a test exception.

**Updating:** the dashboard tells you when a new version is out (release notes under Settings → Updates). Update with one command: `php artisan laracheck:update` (composer update for the package, new migrations, a test event). If you deploy with `composer install`, run `php artisan migrate` afterwards. If you forget, the dashboard detects the pending migrations.

## What it collects

| Area | What you see in the dashboard |
|---|---|
| **Errors** (like Sentry) | PHP exceptions and JavaScript errors from your users' browsers. Stack traces with syntax-highlighted source, framework frames collapsed, and every frame opens the file in your editor (PhpStorm, VS Code, Cursor…). JavaScript errors go through **source maps**, so you see the original file, function and code. Identical errors are grouped into one issue. |
| **Working on issues** | Statuses (unresolved, resolved, "resolve in next release", ignored for 1 h, 24 h, 7 days or until N more events) with regression detection. Assignees, comments with a history of changes, a link to your ticket and a "Create GitHub issue" button with the details filled in. |
| **Releases and deploys** | `php artisan laracheck:deploy`, or automatically from `LARACHECK_RELEASE`. Deploy markers on charts, new issues and regressions per release, p95, 5xx and exceptions before and after each deploy. |
| **Sessions and replays** | Session recordings (rrweb) with a timeline of page views, server requests, PHP exceptions and JavaScript errors. Clicking an entry moves the recording to that moment. Issues and traces have a "Watch session replay" button. |
| **Requests** | Endpoints with request count, average time, p95 and 4xx/5xx share. The slowest requests and the full trace of each one. |
| **Web Vitals** | LCP, INP, CLS, FCP and TTFB from real visits (p75, as in Google Search Console), per page and per device. |
| **Logs** | Everything written with `Log::*` from a chosen level up, searchable and linked to the request or job that wrote it. |
| **SQL** | Three lists: **N+1** suspects, **slow queries** (from `LARACHECK_SLOW_QUERY_MS` up) and all queries. Ten rows each on the overview, full lists with pagination and sorting. The place in your code (`file:line`) and SQL syntax highlighting. |
| **Outgoing HTTP** | Hosts, timings, connection errors. |
| **Queues** | Jobs: processed, failed and retried, with their duration and exception. |
| **Scheduler** | Every scheduled task run, with its status, exit code and duration. The schedule with upcoming runs, tasks that **did not run** when they were due, and a warning when the scheduler (cron) itself stopped. |
| **Mail and notifications** | What was sent, through which channel, and what failed. |
| **Search** | A search box on every list and a global **Ctrl/⌘ + K** palette (also `/`): dashboard pages, issues, sessions, routes, queries, jobs, tasks, hosts. Paste a trace or session ID to open it directly. |
| **Settings** | Theme (system, light, dark), dashboard language (English by default, Polish) and editor, remembered per browser. A read-only view of the current configuration. Works on phones too. |
| **Alerts** | E-mail, Slack, Discord or a webhook. Triggers: new issue, regression, error count, a spike of one issue, p95 response time, 5xx share, Web Vitals, slow SQL queries, queries to a given table, N+1, log messages, failed jobs, failed and missed scheduled tasks, a dead scheduler, failed HTTP calls, and failed mail and notifications. Filters: backend or frontend (JavaScript errors), message, route, table, SQL fragment, query duration, log level, job class, host. |
| **Weekly digest** | An e-mail every week: errors, new issues, regressions, slowest endpoints, failed jobs and cron, compared with the week before. |
| **Suspicious activity** (beta) | 52 predefined threats from the OWASP Top 10:2025, OWASP Automated Threats and beyond, found in the requests, logins and errors laracheck records: SQL injection, XSS, path traversal, SSRF, known CVE exploits (Laravel Ignition, PHPUnit…), web shells, `.env` probes, scanners, brute force, credential stuffing, account takeover, card testing, SMS pumping and more. Each finding names who, how often and the OWASP or CWE entry. Plus 14 checks of your configuration and security headers. It blocks nothing and is no WAF: findings are leads to check. |
| **WebSockets** (beta) | Every broadcast (Reverb, Pusher, Ably…) with its channels, time, payload size and failures, how `/broadcasting/auth` answers, and the WebSocket connections your pages open: connects, disconnects and close codes in plain words, message counts, also on the session timeline. Never the content of a payload or a message. |
| **Migrations** (beta) | Every `migrate`, `rollback`, `fresh`, `refresh` and `reset` with release, user and server, each migration's time and SQL (values replaced by `?`) and the error that stopped it. Migrations deployed but never run, rollbacks in production and slow migrations that may lock a table. |

## How it works

- The package listens to Laravel's events: exceptions, `QueryExecuted`, `RequestHandled`, queue, scheduler, mail, notification and HTTP client events. You don't change your app's code.
- Everything from one request, job or scheduled task is buffered and stored in one go **after the response was sent** to the browser (`terminate`), so your users never wait for it.
- Data goes to `laracheck_*` tables in your app's database. Supported databases: MySQL, MariaDB, PostgreSQL and SQLite. The tables can live on a separate connection (`LARACHECK_DB_CONNECTION`).
- laracheck never stores:
  - its own dashboard or the queries it runs itself;
  - SQL parameter values;
  - `Authorization` and `Cookie` headers, or fields like `password` and `token`.
- A storage problem, such as missing tables, never breaks your app.
- In your app's own test suite (PHPUnit, Pest) laracheck is off by default.

### Frontend: JavaScript errors and session replays

laracheck adds a small script to every HTML page of your app (≈18 KB, about 7 KB gzipped; `<script async>` right after `<meta charset>`). No code changes, also with Inertia, Livewire or Vite. To place it yourself, set `LARACHECK_BROWSER_INJECT=false` and add `@laracheckBrowser` to your layout.

- It collects unhandled errors and rejected promises (`window.onerror`, `unhandledrejection`), page views (including `pushState` in SPAs), Core Web Vitals and breadcrumbs: clicks, `fetch`/XHR with their status, `console.error`.
- It records sessions with [rrweb](https://github.com/rrweb-io/rrweb). The recorder (73 KB) is only loaded for sessions that are recorded:
  - `LARACHECK_REPLAY_SAMPLE_RATE` (10% by default) of sessions are recorded in full;
  - in the others, the last minute is kept in memory and sent only when a JavaScript error happens.
- **Linking with the server:** each session has an ID. The page sends it in the `laracheck_sid` cookie, and every same-origin `fetch` and XHR sends it in the `X-Laracheck-Session` header, so requests and PHP exceptions are stored with the session ID. The server answers with an `X-Laracheck-Trace` header, which ends up in the breadcrumbs of JavaScript errors, and every page view knows the trace of the request that rendered it. laracheck measures and corrects the difference between the browser's and the server's clocks, so everything lands on the recording's timeline.
- **Privacy:** what users type into form fields is never recorded. `data-laracheck-mask` hides an element's text, `data-laracheck-block` leaves an element out of recordings, and `LARACHECK_REPLAY_MASK_TEXT=true` hides all text.
- Data is sent to `POST /laracheck/ingest` in your own app: gzip-compressed, with a payload size limit and rate limits per browser session (`LARACHECK_BROWSER_RATE_LIMIT`, 120/min) and per IP (`LARACHECK_BROWSER_IP_RATE_LIMIT`, 5000/min, high enough for offices and proxies). Rejected payloads are counted and the Sessions page warns about them.

```js
// optional, in your frontend code
window.Laracheck?.captureException(error, { orderId: 42 });
window.Laracheck?.addBreadcrumb('cart', 'Product added');
window.Laracheck?.setContext({ plan: 'pro' });
```

## Configuration

Everything works without configuration. The settings changed most often, in `.env`:

| Variable | Default | Description |
|---|---|---|
| `LARACHECK_ENABLED` | on (except in tests) | Main switch. |
| `LARACHECK_PATH` | `laracheck` | Dashboard URL path. |
| `LARACHECK_ALLOWED_EMAILS` | – | Who can open the dashboard in production. |
| `LARACHECK_SAMPLE_RATE` | `1.0` | Share of requests and jobs whose performance data is stored. Errors are always stored. With heavy traffic, set e.g. `0.2`. |
| `LARACHECK_RETENTION_DAYS` | `14` | Raw events older than this are deleted. Issues are kept. |
| `LARACHECK_DB_CONNECTION` | default connection | A separate database for monitoring data. |
| `LARACHECK_RELEASE` | – | E.g. the commit SHA. Shows which release an error appeared in; a new value is recorded as a deploy. |
| `LARACHECK_CAPTURE_BODY` | `false` | Store the request body with errors (sensitive fields masked). |
| `LARACHECK_SLOW_QUERY_MS` | `100` | From how many ms a query is listed under "Slow queries". |
| `LARACHECK_LOCALE` | `en` | Default dashboard language and language of alert e-mails (`en`, `pl`). Everyone can change it for themselves in Settings. |
| `LARACHECK_THEME` | `system` | Default theme: `system`, `light`, `dark`. |
| `LARACHECK_BROWSER` | `true` | The browser SDK (JavaScript errors, sessions, replays, Web Vitals). |
| `LARACHECK_BROWSER_INJECT` | `true` | Add the script to HTML pages automatically. With `false`, use `@laracheckBrowser`. |
| `LARACHECK_REPLAY_SAMPLE_RATE` | `0.1` | Share of sessions recorded in full. |
| `LARACHECK_REPLAY_ERROR_SAMPLE_RATE` | `1.0` | Share of the other sessions that keep the last minute before a JavaScript error. |
| `LARACHECK_REPLAY_MASK_TEXT` | `false` | Hide all page text in recordings. |
| `LARACHECK_REPLAY_MODE` | `sampled` | `sampled`: a share of sessions in full (above). `errors`: every session is recorded, and when it ends the recording is deleted unless an error happened (JavaScript or a PHP exception of its requests); then only `LARACHECK_REPLAY_ERROR_BEFORE` seconds before (30) to `LARACHECK_REPLAY_ERROR_AFTER` seconds after (15) each error are kept. Also switchable in Settings. |
| `LARACHECK_REPLAY_MAX_SESSION_MB` | `25` | A session's recording stops at this size, so a tab left open for hours cannot fill the database. |
| `LARACHECK_REPLAY_STORAGE` | `database` | Where recordings are kept: `database`, or a disk from `config/filesystems.php` (`local`, `s3`...). On a disk each chunk is a gzipped file and the database keeps only its metadata. Use a disk every server can reach when the app runs on several servers or in containers. |
| `LARACHECK_REPLAY_PATH` | `laracheck/replays` | Folder on that disk, one subfolder per session. |
| `LARACHECK_SOURCEMAPS_PATH` | `public/` | Folder with your `.map` files (same layout as `public/`), when you keep maps off the web server. In Vite, set `build.sourcemap: 'hidden'`. |
| `LARACHECK_EDITOR` | – | Default editor for file links (`phpstorm`, `vscode`, `cursor`, `zed`…). Everyone can change it for themselves in Settings. |
| `LARACHECK_LOG_LEVEL` | `info` | Lowest log level stored (`LARACHECK_LOGS=false` turns logs off). |
| `LARACHECK_DIGEST_EMAILS` | – | Recipients of the weekly digest (comma separated). |
| `LARACHECK_GITHUB_REPO` | – | `owner/repo` for the "Create GitHub issue" button. |
| `LARACHECK_UPDATE_CHECK` | `true` | Check for new laracheck versions (only the package name is sent). |
| `LARACHECK_SECURITY` | `true` | Suspicious activity: attack signatures in URLs, failed logins and the other security events. |
| `LARACHECK_SECURITY_IGNORE_IPS` | – | IP addresses never recorded as suspicious (your own scanner or uptime monitor). |
| `LARACHECK_SECURITY_AUTOMATION` | `true` | List scripted clients and headless browsers (outside `api/*`). Turn off when integrations call your web routes. |
| `LARACHECK_SECURITY_ALLOWED_HOSTS` | – | Extra hosts `X-Forwarded-Host` may name (multi-domain apps). |
| `LARACHECK_WEBSOCKETS` | `true` | Record broadcasts and the WebSocket connections the browser SDK sees. |
| `LARACHECK_MIGRATIONS` | `true` | Record migration runs. |
| `LARACHECK_MIGRATIONS_SLOW_MS` | `10000` | From how many ms a migration is listed as slow. |

Full configuration: `php artisan vendor:publish --tag=laracheck-config`.

## Commands

| Command | What it does |
|---|---|
| `php artisan laracheck:install` | Creates or updates the tables. |
| `php artisan laracheck:test` | Stores a test exception. |
| `php artisan laracheck:update` | Updates the package, runs its new migrations and checks that it works. |
| `php artisan laracheck:deploy [release]` | Marks a deploy (default: `LARACHECK_RELEASE`, then the current git commit). Best at the end of your deploy script. |
| `php artisan laracheck:digest --to=you@company.com` | Sends the weekly digest right away. |
| `php artisan laracheck:alerts` / `laracheck:prune` | Run by the scheduler: threshold alerts and schedule checks / removal of old data. |

## Using it in code (optional)

```php
use Phpguard\Laracheck\Facades\Laracheck;

Laracheck::captureException($e, ['order_id' => $order->id]);   // a handled exception with context
Laracheck::addBreadcrumb('checkout', 'Cart validated');

// in your app's tests: events kept in memory instead of the database
$store = Laracheck::fake();
```

## Limitations

- Data lives in your app's database. With very heavy traffic, lower `LARACHECK_SAMPLE_RATE` or use a separate connection.
- JavaScript errors are grouped by class and message (file and function names change with every build).
- No function-level profiling.
- One app, one dashboard. There is no view across several apps.

## Development

**Quick live preview:** `scripts/demo.sh` sets up a fresh Laravel app next to the repository (`../laracheck-demo`) with laracheck linked to this folder. It adds example routes (errors, N+1, a slow endpoint, HTTP, mail, jobs, cron) and a `/demo/shop` page with JavaScript errors to click (every session is recorded), generates traffic and opens the dashboard. Running it again only adds more traffic. Another folder or port: `scripts/demo.sh ~/demo 8010`.

The dashboard is Blade views with Tailwind CSS v4, compiled to `resources/dist/laracheck.css` (together with the Geist fonts). The scripts (`resources/js`: the browser SDK, the rrweb recorder and player, the dashboard script) are bundled by esbuild into `resources/dist`. The built files are committed, so apps installing the package don't need Node. After changing views, `resources/css` or `resources/js`:

```bash
npm install && npm run build      # or: npm run watch (CSS only)
```

**Overhead:** `php scripts/benchmark.php` serves the same route (50 SQL queries and 5 logs by default) without laracheck, with laracheck on a request left out by sampling, and on a recorded one, each in a fresh process, and prints the time added to each request and the time spent storing after the response. Options: `--requests=500 --queries=50 --logs=5 --rounds=3`. It uses in-memory SQLite, so the storing time is a lower bound.

Dashboard texts are written in English in the views (`I18n::t('…')`), with Polish translations in `lang/pl.json`. A test makes sure every text has a translation.

Tests:

```bash
composer install
vendor/bin/phpunit                                            # in-memory SQLite
LARACHECK_TEST_DB=mysql LARACHECK_TEST_DB_PORT=3306 vendor/bin/phpunit   # also mariadb / pgsql
```
