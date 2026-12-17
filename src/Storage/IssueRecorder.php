<?php

namespace Phpguard\Laracheck\Storage;

use Illuminate\Database\UniqueConstraintViolationException;
use Phpguard\Laracheck\Alerts\IssueAlerts;
use Phpguard\Laracheck\Models\Issue;
use Phpguard\Laracheck\Models\IssueEvent;
use Phpguard\Laracheck\Support\Db;

class IssueRecorder
{
    public function __construct(private Fingerprinter $fingerprinter, private IssueAlerts $alerts) {}

    public function record(array $event, array $meta): IssueEvent
    {
        $fingerprint = $this->fingerprinter->for($event);
        $occurredAt = DatabaseStorage::time($event);

        try {
            [$issue, $issueEvent, $isNew, $isRegression] = $this->store($event, $meta, $fingerprint, $occurredAt);
        } catch (UniqueConstraintViolationException) {
            // Another process created the same issue at the same moment: retry, it now exists.
            [$issue, $issueEvent, $isNew, $isRegression] = $this->store($event, $meta, $fingerprint, $occurredAt);
        }

        $this->alerts->issueOccurred($issue, $isNew, $isRegression);

        return $issueEvent;
    }

    private function store(array $event, array $meta, string $fingerprint, string $occurredAt): array
    {
        return Db::connection()->transaction(function () use ($event, $meta, $fingerprint, $occurredAt) {
            $exception = $event['exception'];
            $issue = Issue::where('fingerprint', $fingerprint)->lockForUpdate()->first();
            $isNew = $issue === null;
            $isRegression = false;

            if ($isNew) {
                $issue = new Issue([
                    'fingerprint' => $fingerprint,
                    'exception_class' => DatabaseStorage::str($exception['class'], 255),
                    'message' => DatabaseStorage::str($exception['message'] ?? '', 5000) ?? '',
                    'file' => DatabaseStorage::str($exception['file'] ?? null, 255),
                    'line' => isset($exception['line']) ? (int) $exception['line'] : null,
                    'level' => DatabaseStorage::str($event['level'] ?? 'error', 16),
                    'platform' => ($event['platform'] ?? 'php') === 'javascript' ? 'javascript' : 'php',
                    'first_release' => $meta['release'] ?? null,
                    'first_seen_at' => $occurredAt,
                ]);
            } elseif ($issue->status === 'resolved' && $issue->resolved_in_release !== null && ($meta['release'] ?? null) === $issue->resolved_in_release) {
                // resolved in the next release: the old release still throwing it is expected
            } elseif ($issue->status === 'resolved') {
                $isRegression = true;
                $issue->status = 'unresolved';
                $issue->resolved_at = null;
                $issue->resolved_in_release = null;
                $issue->is_regression = true;
            }

            $issue->events_count = ($issue->events_count ?? 0) + 1;

            if ($issue->snoozeIsOver()) {
                // "ignore for 24 hours / until 100 more events" is over: back on the list
                $issue->status = 'unresolved';
                $issue->snooze_until = null;
                $issue->snooze_until_events = null;
            }
            $issue->last_seen_at = $occurredAt;
            $issue->environment = $meta['environment'];
            $issue->last_release = $meta['release'] ?? $issue->last_release;
            $issue->save();

            $user = is_array($event['user'] ?? null) ? $event['user'] : [];

            $issueEvent = IssueEvent::create([
                'issue_id' => $issue->id,
                'trace_id' => DatabaseStorage::traceId($event),
                'session_id' => DatabaseStorage::uuid($event['session_id'] ?? null),
                'environment' => $meta['environment'],
                'release' => $meta['release'],
                'server' => $meta['server'],
                'user_identifier' => DatabaseStorage::str($user['id'] ?? $user['email'] ?? null, 255),
                'payload' => array_intersect_key($event, array_flip([
                    'exception', 'level', 'handled', 'request', 'user', 'breadcrumbs', 'context', 'tags', 'runtime',
                ])),
                'occurred_at' => $occurredAt,
            ]);

            return [$issue, $issueEvent, $isNew, $isRegression];
        });
    }
}
