<?php

namespace App\Jobs;

use App\Services\Email\EmailProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class ProcessOperationalEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public bool $failOnTimeout = true;

    public function __construct(public string $deliveryId) {}

    public function handle(EmailProcessor $processor): void
    {
        try {
            $processor->process($this->deliveryId);
        } catch (\Throwable) {
            // A database outage may prevent recording a result. The durable reservation/lease
            // will recover it; never pass raw SQL or transport exceptions to failed_jobs/logs.
            Log::warning('Operational email processing unavailable.', ['delivery_id' => $this->deliveryId, 'reason' => 'processing_unavailable']);
        }
    }
}
