<?php

namespace App\Services\Email;

use App\Jobs\ProcessOperationalEmail;
use App\Models\EmailDelivery;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class EmailDispatcher
{
    public function dispatch(int $limit, bool $recoverOnly = false): array
    {
        if (DB::transactionLevel() !== 0) {
            throw new \LogicException('Email dispatch requires committed transactions.');
        }
        $result = ['found' => 0, 'published' => 0, 'failed' => 0, 'recovered' => 0];
        if (! config('operational_email.enabled') && ! $recoverOnly) {
            return $result;
        }
        $connection = config('operational_email.connection');
        $driver = config('queue.connections.'.$connection.'.driver');
        $retryAfter = config('queue.connections.'.$connection.'.retry_after');
        if (! $recoverOnly && (! in_array($driver, ['database', 'redis', 'sqs', 'beanstalkd'], true) || ($retryAfter !== null && (int) $retryAfter <= 60))) {
            throw new \LogicException('Durable email queue and retry_after above timeout required.');
        }
        $eligible = fn ($q) => $q->where(fn ($q) => $q->where('status', 'processing')->where('locked_until', '<=', now()))
            ->when(! $recoverOnly, fn ($q) => $q->orWhere(fn ($q) => $q->where('status', 'pending')->where('available_at', '<=', now())
                ->where(fn ($q) => $q->whereNull('dispatched_at')->orWhere('dispatched_at', '<=', now()->subSeconds(max(120, (int) config('operational_email.dispatch_lease_seconds')))))));
        $ids = EmailDelivery::where($eligible)->orderBy('available_at')->orderBy('id')->limit(max(1, min(1000, $limit)))->pluck('id');
        $result['found'] = $ids->count();
        foreach ($ids as $id) {
            $claimed = DB::transaction(function () use ($id, $eligible, $recoverOnly, &$result) {
                $delivery = EmailDelivery::whereKey($id)->where($eligible)->lockForUpdate()->first();
                if (! $delivery) {
                    return false;
                }
                if ($delivery->status === 'processing') {
                    app(EmailProcessor::class)->recover($delivery);
                    $result['recovered']++;
                }
                if ($recoverOnly || $delivery->status === 'failed') {
                    return false;
                }
                $delivery->update(['dispatched_at' => now()]);

                return true;
            });
            if (! $claimed) {
                continue;
            }
            try {
                Bus::dispatch((new ProcessOperationalEmail($id))->onConnection($connection)->onQueue(config('operational_email.queue')));
                $result['published']++;
            } catch (\Throwable) {
                $result['failed']++;
                EmailDelivery::whereKey($id)->where('status', 'pending')->update(['dispatched_at' => null, 'last_error' => 'queue_dispatch_failed']);
                Log::warning('Operational email queue unavailable.', ['delivery_id' => $id, 'reason' => 'queue_dispatch_failed']);
            }
        }

        return $result;
    }
}
