# Changelog

All notable changes to laracheck. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/)
and versions follow [Semantic Versioning](https://semver.org/). Each version's section becomes the notes of
its GitHub release, which the dashboard shows under Settings → Updates. Put fixes for vulnerabilities under
a `### Security` heading: the dashboard then marks the update as a security fix.

## [Unreleased]

### Added
- Session replays "only around errors" (Settings, or `LARACHECK_REPLAY_MODE=errors`): every session is recorded,
  recordings of sessions without an error are deleted when they end, the others keep only the seconds before and
  after each JavaScript error or PHP exception.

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
