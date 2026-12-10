<?php

namespace Phpguard\Laracheck\Tests;

use Illuminate\Bus\Queueable;
use Illuminate\Container\Container;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Jobs\Job;
use RuntimeException;

class OrderService
{
    public function process(int $id): void
    {
        throw new RuntimeException("Order {$id} could not be processed");
    }
}

class OrderShipped extends Notification
{
    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)->subject('Shipped')->line('Your order shipped.');
    }
}

class SendInvoice implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function handle(): void {}
}

/** A queued job as a real worker (redis/database/sqs) would hand it over. */
class WorkerJob extends Job implements \Illuminate\Contracts\Queue\Job
{
    public function __construct(Container $container, private string $jobClass, string $queue, private int $attempt = 1)
    {
        $this->container = $container;
        $this->queue = $queue;
        $this->connectionName = 'redis';
    }

    public function getJobId()
    {
        return 'job-1';
    }

    public function getRawBody()
    {
        return json_encode(['displayName' => $this->jobClass, 'job' => 'Illuminate\\Queue\\CallQueuedHandler@call', 'data' => []]);
    }

    public function attempts()
    {
        return $this->attempt;
    }
}
