<?php

namespace App\Services\Notifications;

use App\Jobs\ProcessNotificationOutbox;
use App\Models\NotificationOutbox;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OutboxDispatcher
{
    public function dispatch(int $limit): int
    {
        return $this->dispatchWithResult($limit)['published'];
    }

    /** @return array{found: int, published: int, failed: int} */
    public function dispatchWithResult(int $limit): array
    {
        if (DB::transactionLevel() !== 0) {
            throw new \LogicException('Dispatch must run outside business transactions.');
        }
        $connection = config('notification_outbox.connection');
        if (! in_array(config('queue.connections.'.$connection.'.driver'), ['database', 'redis', 'sqs', 'beanstalkd'], true)) {
            throw new \LogicException('A durable asynchronous queue is required.');
        }
        $retryAfter = config('queue.connections.'.$connection.'.retry_after');
        if ($retryAfter !== null && (int) $retryAfter <= min(60, max(1, (int) config('notification_outbox.timeout')))) {
            throw new \LogicException('Queue retry_after must exceed the job timeout.');
        }
        $eligible = fn ($q) => $q->where(fn ($q) => $q->where('status', 'pending')->where('available_at', '<=', now())
            ->where(fn ($q) => $q->whereNull('dispatched_at')->orWhere('dispatched_at', '<=', now()->subSeconds(max(120, (int) config('notification_outbox.dispatch_lease_seconds'))))))
            ->orWhere(fn ($q) => $q->where('status', 'processing')->where('locked_until', '<=', now()));
        $ids = NotificationOutbox::where($eligible)->orderBy('available_at')->orderBy('id')->limit(max(1, min(1000, $limit)))->pluck('id');
        $sent = 0;
        $failed = 0;
        foreach ($ids as $id) {
            $claimed = DB::transaction(function () use ($id, $eligible) {
                $event = NotificationOutbox::whereKey($id)->where($eligible)->lockForUpdate()->first();
                if (! $event) {
                    return false;
                }
                if ($event->status === 'processing') {
                    $event->status = 'pending';
                    $event->lease_token = null;
                    $event->locked_until = null;
                }
                $event->dispatched_at = now();
                $event->save();

                return true;
            });
            if (! $claimed) {
                continue;
            }
            try {
                Bus::dispatch((new ProcessNotificationOutbox($id))->onConnection($connection)->onQueue(config('notification_outbox.queue')));
                $sent++;
            } catch (\Throwable) {
                $failed++;
                NotificationOutbox::whereKey($id)->where('status', 'pending')->update(['dispatched_at' => null, 'last_error' => 'queue_dispatch_failed']);
                Log::warning('Internal notification queue dispatch failed.', ['outbox_id' => $id, 'reason' => 'queue_dispatch_failed']);
            }
        }

        return ['found' => $ids->count(), 'published' => $sent, 'failed' => $failed];
    }
}
