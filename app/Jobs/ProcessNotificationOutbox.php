<?php

namespace App\Jobs;

use App\Services\Notifications\OutboxProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessNotificationOutbox implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout;

    public bool $failOnTimeout = true;

    public function __construct(public string $outboxId)
    {
        $this->timeout = min(60, max(1, (int) config('notification_outbox.timeout', 60)));
    }

    public function handle(OutboxProcessor $processor): void
    {
        $processor->process($this->outboxId);
    }
}
