<?php

namespace App\Services\Notifications;

use App\Enums\UserRole;
use App\Models\NotificationOutbox;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class OutboxProcessor
{
    public function claim(string $id): ?string
    {
        return DB::transaction(function () use ($id) {
            $event = NotificationOutbox::lockForUpdate()->find($id);
            if (! $event || in_array($event->status, ['processed', 'failed'], true) || $event->available_at->isFuture()
                || ($event->status === 'processing' && $event->locked_until?->isFuture())) {
                return null;
            }
            if ($event->attempts >= max(1, (int) config('notification_outbox.max_attempts'))) {
                $event->update(['status' => 'failed', 'last_error' => 'attempts_exhausted', 'lease_token' => null, 'locked_until' => null]);

                return null;
            }
            $token = (string) Str::uuid();
            $event->update(['status' => 'processing', 'attempts' => $event->attempts + 1, 'total_attempts' => $event->total_attempts + 1,
                'lease_token' => $token, 'locked_until' => now()->addSeconds(max(120, (int) config('notification_outbox.lease_seconds')))]);

            return $token;
        });
    }

    public function process(string $id): void
    {
        $token = $this->claim($id);
        if ($token === null) {
            return;
        }
        try {
            DB::transaction(function () use ($id, $token) {
                $event = NotificationOutbox::whereKey($id)->where('status', 'processing')->where('lease_token', $token)->lockForUpdate()->first();
                if (! $event) {
                    return;
                }
                $outcome = app(OutboxDelivery::class)->deliver($event);
                $event->update(['status' => 'processed', 'outcome' => $outcome, 'processed_at' => now(), 'last_error' => null, 'lease_token' => null, 'locked_until' => null]);
            }, 3);
        } catch (\Throwable) {
            DB::transaction(function () use ($id, $token) {
                $event = NotificationOutbox::whereKey($id)->where('status', 'processing')->where('lease_token', $token)->lockForUpdate()->first();
                if (! $event) {
                    return;
                }
                $backoff = config('notification_outbox.backoff', [30, 120, 600, 1800]);
                $delay = max(1, (int) ($backoff[min($event->attempts - 1, count($backoff) - 1)] ?? 60));
                $event->update(['status' => $event->attempts >= max(1, (int) config('notification_outbox.max_attempts')) ? 'failed' : 'pending',
                    'last_error' => 'delivery_failed', 'available_at' => now()->addSeconds($delay), 'dispatched_at' => null, 'lease_token' => null, 'locked_until' => null]);
            });
            Log::warning('Internal notification delivery failed.', ['outbox_id' => $id, 'reason' => 'delivery_failed']);
        }
    }

    public function retry(string $id, User $actor): void
    {
        DB::transaction(function () use ($id, $actor) {
            $actor = User::with('employee')->lockForUpdate()->findOrFail($actor->id);
            abort_unless($actor->role === UserRole::Admin && $actor->canAccessSystem(), 403);
            $event = NotificationOutbox::lockForUpdate()->findOrFail($id);
            abort_unless($event->status === 'failed', 409);
            $event->update(['status' => 'pending', 'attempts' => 0, 'available_at' => now(), 'dispatched_at' => null, 'lease_token' => null, 'locked_until' => null,
                'retry_count' => $event->retry_count + 1, 'retried_by' => $actor->id, 'retried_at' => now()]);
        });
    }
}
