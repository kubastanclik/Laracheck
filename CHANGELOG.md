# Changelog

All notable changes to laracheck. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/)
and versions follow [Semantic Versioning](https://semver.org/). Each version's section becomes the notes of
its GitHub release, which the dashboard shows under Settings → Updates. Put fixes for vulnerabilities under
a `### Security` heading: the dashboard then marks the update as a security fix.

## [Unreleased]

### Changed
- Lower overhead per request. A request left out by `LARACHECK_SAMPLE_RATE` no longer reads the config for every
  SQL query, looks up the logged-in user or serializes log context that would be dropped anyway: about 0.45 µs per
  query instead of 2.4 µs. A recorded request is cheaper too (about 3 µs per query instead of 5 µs). Breadcrumbs are
  kept as before, so exceptions in requests that are not sampled still have their context.

## [0.2.1] - 2026-12-22

### Fixed
- Migrations page on Laravel 11 and 12: a failed `php artisan migrate` was stored without its error message (those
  versions report the exception only after the command ended). An exception a migration reports and survives no
  longer marks the run as failed.
- A migrate run, and the warnings it flushes with it, no longer counts as a deploy of the release on the charts.
- CI: the test suite runs on Laravel 11 again (Composer refuses its releases by default because of security
  advisories; Laravel 11 no longer gets security fixes) and the GitHub Actions run on Node 24.

## [0.2.0] - 2026-12-22

First release on Packagist.

### Changed
- The Composer package is now `kubastanclik/laracheck` (the `phpguard` vendor on Packagist belongs to another
  project). The PHP namespace stays `Phpguard\Laracheck`, so nothing changes in your code: only the
  `composer require` line.

### Added
- Session replays "only around errors" (Settings, or `LARACHECK_REPLAY_MODE=errors`): every session is recorded,
  recordings of sessions without an error are deleted when they end, the others keep only the seconds before and
  after each JavaScript error or PHP exception.
- "Suspicious activity" page (beta), right under Overview: 52 predefined threats. 17 follow the OWASP Top 10:2025
  and OWASP Automated Threats: SQL injection, XSS, command injection, path traversal and SSRF in request URLs,
  sensitive file probes (`.env`, `.git`, backups), scanners, brute force, credential stuffing, lockouts, floods of
  401/403/404/419/429 per IP, outgoing calls to cloud metadata or internal hosts, SQL syntax errors and invalid MACs.
  35 go beyond the Top 10: known CVE exploits (Ignition, PHPUnit, PHP-CGI, OGNL, Spring4Shell…), web shells, botnet
  and CMS probes, template injection, XXE, NoSQL and LDAP injection, CRLF, insecure deserialization, prototype
  pollution, remote file inclusion, null bytes, open redirects, Host header poisoning, IP spoofing headers, method
  tampering, unsigned JWTs, dangerous uploads, session IDs and credentials in URLs, account takeover (a login after
  failed ones), 2FA code guessing (Fortify), fake registrations, password reset abuse, accounts used from many IPs,
  card testing, SMS pumping, mail floods, request floods, ID enumeration, oversized pages, scripted clients and
  fuzzing for 5xx. It also checks 14 settings and security headers (debug mode and Debugbar in production, HTTPS,
  session cookies, CORS, bcrypt rounds, log level, X-Frame-Options, nosniff, HSTS, CSP). Security events are
  recorded for every request, whatever the sample rate, in the new `laracheck_security_events` table (run the
  migration), together with failed and successful logins, registrations and reset links from Laravel's Auth events.
  Configure it under `laracheck.security` (`LARACHECK_SECURITY`, `LARACHECK_SECURITY_IGNORE_IPS`,
  `LARACHECK_SECURITY_AUTOMATION`, `LARACHECK_SECURITY_ALLOWED_HOSTS`, thresholds).
- "WebSockets" page (beta), under Suspicious activity. Every broadcast (Reverb, Pusher, Ably...) is timed on its
  way through the command bus, sent right away or by a queue worker: event, channels, payload size, failures. The
  browser SDK notices the WebSocket connections pages open (Laravel Echo or any other client): when they connected,
  close codes explained (Pusher protocol 4xxx included), message counts and sizes, also on the session timeline. The
  page also shows the detected broadcasting setup and how `/broadcasting/auth` answers. Never the content of a payload
  or a message; WebSocket URLs are kept without their query string. New tables `laracheck_broadcasts` and
  `laracheck_websocket_connections` (run the migration), `LARACHECK_WEBSOCKETS=false` turns it off.
- "Migrations" page (beta), under WebSockets. Every `php artisan migrate`, `migrate:rollback`, `fresh`, `refresh` and
  `reset` (and migrations run from code) is recorded when it ends: command, status, release, user and server, and per
  migration its time, query count, SQL with values replaced by `?` and the error that stopped it. Lists migrations
  that are deployed but never ran and ones that ran but whose file is gone, flags rollbacks and resets (red in
  production) and slow migrations (`LARACHECK_MIGRATIONS_SLOW_MS`, 10 s). Kept for a year at least. New tables
  `laracheck_migration_runs` and `laracheck_migration_steps`; `LARACHECK_MIGRATIONS=false` turns it off.

### Fixed
- Sessions went missing when many visitors shared one IP (office network, reverse proxy): the ingest rate limit
  now counts per browser session (`LARACHECK_BROWSER_RATE_LIMIT`, 120/min) with a high per-IP safety limit
  (`LARACHECK_BROWSER_IP_RATE_LIMIT`, 5000/min). Rejected payloads are counted and shown on the Sessions page.
- The ingest endpoint no longer answers 500 when the app's cache store fails, e.g. the `database` cache deadlocking
  (`SQLSTATE[40001] 1213`) when many tabs behind one IP update the same rate limit counter: the payload goes through.
- Playing a long session replay no longer runs out of PHP memory: the recording is streamed chunk by chunk.
- A session's recording stops at `LARACHECK_REPLAY_MAX_SESSION_MB` (25 MB by default); the browser SDK is told to stop.

### Added
- Update checks: the dashboard announces new versions with their release notes, `php artisan laracheck:update`.
- "Open in editor" links on stack frames and query locations (PhpStorm, VS Code, Cursor, Zed...), set per browser.
- Scheduler monitoring: the schedule with next runs, runs that never happened, a warning when cron stopped.
- Releases: `php artisan laracheck:deploy`, deploy markers on charts, before/after comparison, "resolve in next release".
- Source maps for JavaScript errors: original file, line, function and code.
- Issue workflow: assignee, comments and history, ignore for a while or until N more events, GitHub issue link.
- Core Web Vitals (LCP, INP, CLS, FCP, TTFB) from real visits.
- Logs: `Log::*` messages, searchable and linked to their request or job.
- Weekly digest by e-mail (`LARACHECK_DIGEST_EMAILS`, `php artisan laracheck:digest`).
- Alert rules for slow queries, queries to a table, N+1, issue spikes, 5xx rate, failed HTTP calls and mail,
  with filters (frontend or backend errors, table, route, host, job...).
- Browser SDK: JavaScript errors and session replays linked to server requests and exceptions.
- Search on every list and a Ctrl/Cmd + K command palette.
- Settings: theme and language (English, Polish).
- Syntax highlighting for stack traces and SQL.

## [0.1.0] - 2026-12-10

### Added
- First version: exceptions, requests, SQL with N+1 detection, outgoing HTTP, queues, scheduler,
  mail and notifications, alerts by e-mail, Slack, Discord and webhooks.

[Unreleased]: https://github.com/kubastanclik/Laracheck/compare/v0.2.1...HEAD
[0.2.1]: https://github.com/kubastanclik/Laracheck/compare/v0.2.0...v0.2.1
[0.2.0]: https://github.com/kubastanclik/Laracheck/releases/tag/v0.2.0
