<?php

namespace Phpguard\Laracheck;

use Illuminate\Auth\Events\Failed as LoginFailed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\PasswordResetLinkSent;
use Illuminate\Auth\Events\Registered;
use Illuminate\Cache\Events\CacheHit;
use Illuminate\Cache\Events\CacheMissed;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskSkipped;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Client\Events\ConnectionFailed;
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobReleasedAfterException;
use Illuminate\Queue\Events\Looping;
use Illuminate\Queue\Events\WorkerStopping;
use Phpguard\Laracheck\Scheduling\ScheduleMonitor;
use Phpguard\Laracheck\Security\ConfigChecks;
use Phpguard\Laracheck\Scheduling\TaskName;
use Throwable;

/**
 * Turns Laravel framework events into laracheck events.
 */
class EventSubscriber
{
    /** @var array<int, float> job/task object id => start time */
    private array $started = [];

    /** @var array<int, true> scheduled tasks already recorded (Finished + Failed fire for one failing run) */
    private array $recordedTasks = [];

    /** @var array<int, true> laracheck's own scheduled commands (alerts, prune): never recorded */
    private array $ownTasks = [];

    public function __construct(private Recorder $recorder) {}

    public function subscribe(Dispatcher $events): array
    {
        return [
            RequestHandled::class => 'requestHandled',
            QueryExecuted::class => 'queryExecuted',
            CacheHit::class => fn () => $this->recorder->cacheHit(),
            CacheMissed::class => fn () => $this->recorder->cacheMiss(),
            ResponseReceived::class => 'httpResponse',
            ConnectionFailed::class => 'httpFailed',
            JobProcessing::class => 'jobProcessing',
            JobProcessed::class => 'jobProcessed',
            JobFailed::class => 'jobFailed',
            JobReleasedAfterException::class => 'jobReleased',
            Looping::class => 'flushIfPending',
            WorkerStopping::class => 'flushIfPending',
            ScheduledTaskStarting::class => 'taskStarting',
            ScheduledTaskFinished::class => 'taskFinished',
            ScheduledTaskFailed::class => 'taskFailed',
            ScheduledTaskSkipped::class => 'taskSkipped',
            MessageSent::class => 'mailSent',
            NotificationSent::class => 'notificationSent',
            NotificationFailed::class => 'notificationFailed',
            MessageLogged::class => 'messageLogged',
            LoginFailed::class => 'loginFailed',
            Lockout::class => 'lockout',
            Login::class => fn (Login $e) => $this->accountEvent('login', $e->user),
            Registered::class => fn (Registered $e) => $this->accountEvent('registered', $e->user),
            PasswordResetLinkSent::class => fn (PasswordResetLinkSent $e) => $this->accountEvent('reset_requested', $e->user),
            // Laravel Fortify (optional): a wrong two-factor code
            'Laravel\\Fortify\\Events\\TwoFactorAuthenticationFailed' => fn ($e) => $this->accountEvent('otp_failed', $e->user ?? null),
        ];
    }

    public function requestHandled(RequestHandled $event): void
    {
        if (! $this->recorder->shouldIgnoreRequest($event->request)) {
            $this->recorder->recordRequest($event->request, $event->response->getStatusCode());
            $this->recorder->inspectRequest($event->request, $event->response->getStatusCode());
            ConfigChecks::observe($event->request, $event->response);
        }
    }

    /** Successful logins, registrations, reset links and wrong 2FA codes, with the user's e-mail. */
    private function accountEvent(string $kind, mixed $user): void
    {
        $id = is_object($user) && method_exists($user, 'getAuthIdentifier') ? $user->getAuthIdentifier() : null;
        $email = is_object($user) ? ($user->email ?? null) : null;

        $this->recorder->recordSecurity($kind, [
            'user_id' => is_scalar($id) ? (string) $id : null,
            'identifier' => is_string($email) ? mb_strtolower(trim($email)) : null,
        ]);
    }

    /** Only the login (e-mail, username...) is kept, never the password. */
    public function loginFailed(LoginFailed $event): void
    {
        $credentials = array_filter((array) $event->credentials, fn ($v, $k) => is_string($v) && ! str_contains(strtolower((string) $k), 'password'), ARRAY_FILTER_USE_BOTH);
        $key = array_values(array_intersect(['email', 'username', 'login', 'name', 'phone'], array_keys($credentials)))[0] ?? array_key_first($credentials);

        $this->recorder->recordSecurity('login_failed', [
            'identifier' => $key !== null ? mb_strtolower(trim(mb_substr($credentials[$key], 0, 255))) : null,
        ]);
    }

    public function lockout(Lockout $event): void
    {
        $this->recorder->recordSecurity('lockout', [], $event->request);
    }

    public function queryExecuted(QueryExecuted $event): void
    {
        $this->recorder->recordQuery($event->sql, (float) $event->time, $event->connectionName);
    }

    public function httpResponse(ResponseReceived $event): void
    {
        $stats = $event->response->transferStats;

        $this->recorder->record([
            'type' => 'outgoing_request',
            'method' => $event->request->method(),
            'url' => $this->stripQuery($event->request->url()),
            'status' => $event->response->status(),
            'duration_ms' => $stats ? round($stats->getTransferTime() * 1000, 3) : 0.0,
            'failed' => false,
        ]);
        $this->recorder->addBreadcrumb('http', $event->request->method().' '.$this->stripQuery($event->request->url()).' → '.$event->response->status());
    }

    public function httpFailed(ConnectionFailed $event): void
    {
        $this->recorder->record([
            'type' => 'outgoing_request',
            'method' => $event->request->method(),
            'url' => $this->stripQuery($event->request->url()),
            'status' => null,
            'duration_ms' => 0.0,
            'failed' => true,
        ], always: true);
    }

    public function jobProcessing(JobProcessing $event): void
    {
        $this->started[spl_object_id($event->job)] = microtime(true);

        // Sync jobs run inside the current request/command: keep its trace.
        if ($event->connectionName !== 'sync') {
            $this->recorder->flush(); // leftovers (e.g. an exception reported after the previous job)
            $this->recorder->startTrace();
        }
    }

    public function jobProcessed(JobProcessed $event): void
    {
        $this->recordJob($event->connectionName, $event->job, 'processed');
    }

    public function jobFailed(JobFailed $event): void
    {
        $this->recordJob($event->connectionName, $event->job, 'failed', $event->exception);
    }

    public function jobReleased(JobReleasedAfterException $event): void
    {
        $this->recordJob($event->connectionName, $event->job, 'released');
    }

    public function flushIfPending(): void
    {
        if ($this->recorder->hasPendingEvents()) {
            $this->recorder->flush();
        }
    }

    public function taskStarting(ScheduledTaskStarting $event): void
    {
        $id = spl_object_id($event->task);
        $this->recorder->flush();
        unset($this->recordedTasks[$id]);

        $name = $this->taskName($event->task);
        if (TaskName::isOwn($name)) {
            $this->ownTasks[$id] = true;
            $this->recorder->startTrace(active: false);

            return;
        }

        ScheduleMonitor::taskStarted($name);
        $this->recorder->startTrace();
    }

    public function taskFinished(ScheduledTaskFinished $event): void
    {
        $failed = $event->task->exitCode !== null && (int) $event->task->exitCode !== 0;
        $this->recordTask($event->task, $failed ? 'failed' : 'finished', $event->runtime);
    }

    public function taskFailed(ScheduledTaskFailed $event): void
    {
        $this->recordTask($event->task, 'failed', property_exists($event, 'runtime') ? (float) $event->runtime : 0.0);
    }

    public function taskSkipped(ScheduledTaskSkipped $event): void
    {
        $this->recordTask($event->task, 'skipped', 0.0);
    }

    public function mailSent(MessageSent $event): void
    {
        if (isset($event->data['__laravel_notification'])) {
            return; // recorded once, as a notification
        }

        $this->recorder->record([
            'type' => 'notification',
            'kind' => 'mail',
            'name' => $event->data['__laravel_mailable'] ?? ($event->message->getSubject() ?: 'mail'),
            'channel' => 'mail',
            'failed' => false,
        ]);
    }

    public function notificationSent(NotificationSent $event): void
    {
        $this->recordNotification($event->notification, $event->channel, false);
    }

    public function notificationFailed(NotificationFailed $event): void
    {
        $this->recordNotification($event->notification, $event->channel, true);
    }

    public function messageLogged(MessageLogged $event): void
    {
        $this->recorder->addBreadcrumb('log.'.$event->level, mb_substr((string) $event->message, 0, 500));
        $this->recorder->recordLog((string) $event->level, (string) $event->message, (array) $event->context);
    }

    private function recordJob(string $connection, Job $job, string $status, ?Throwable $exception = null): void
    {
        $start = $this->started[spl_object_id($job)] ?? null;
        unset($this->started[spl_object_id($job)]);

        $this->recorder->record([
            'type' => 'job',
            'job' => $this->jobName($job),
            'queue' => $job->getQueue(),
            'connection' => $connection,
            'status' => $status,
            'attempt' => $job->attempts(),
            'duration_ms' => $start ? round((microtime(true) - $start) * 1000, 3) : 0.0,
            'exception' => $exception ? $exception::class.': '.mb_substr($exception->getMessage(), 0, 2000) : null,
        ], always: $status !== 'processed');

        if ($connection !== 'sync') {
            $this->recorder->flush();
            $this->recorder->endTrace(); // the worker polling for the next job is not part of any trace
        }
    }

    private function recordTask(ScheduledEvent $task, string $status, float $runtimeSeconds): void
    {
        $id = spl_object_id($task);
        if (isset($this->ownTasks[$id])) {
            unset($this->ownTasks[$id]);
            $this->recorder->endTrace();

            return;
        }
        if (isset($this->recordedTasks[$id])) {
            return;
        }
        $this->recordedTasks[$id] = true;

        $this->recorder->record([
            'type' => 'scheduled_task',
            'task' => $this->taskName($task),
            'expression' => $task->getExpression(),
            'status' => $status,
            'exit_code' => $task->exitCode,
            'duration_ms' => round($runtimeSeconds * 1000, 3),
        ], always: true);

        $this->recorder->flush();
        $this->recorder->endTrace();
    }

    private function recordNotification(object $notification, string $channel, bool $failed): void
    {
        $this->recorder->record([
            'type' => 'notification',
            'kind' => 'notification',
            'name' => $notification::class,
            'channel' => $channel,
            'failed' => $failed,
        ], always: $failed);
    }

    private function jobName(Job $job): string
    {
        try {
            return $job->resolveName();
        } catch (Throwable) {
            return $job->getName();
        }
    }

    /** "'/usr/bin/php8.4' 'artisan' reports:daily" → "php artisan reports:daily" */
    private function taskName(ScheduledEvent $task): string
    {
        return TaskName::of($task);
    }

    private function stripQuery(string $url): string
    {
        return strtok($url, '?') ?: $url;
    }
}
