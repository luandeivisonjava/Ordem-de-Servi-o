<?php

namespace App\Services\Email;

use App\Enums\UserRole;
use App\Mail\OperationalEventMail;
use App\Models\EmailDelivery;
use App\Models\EmailDeliveryAttempt;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class EmailProcessor
{
    public function recover(EmailDelivery $delivery): void
    {
        // Called only while owning the delivery row lock. Never resend an uncertain SMTP handoff.
        $unknown = $delivery->transmitting_at !== null;
        $code = $unknown ? 'smtp_outcome_unknown' : 'preparation_abandoned';
        $delivery->deliveryAttempts()->whereNull('finished_at')->update(['status' => $unknown ? 'unknown' : 'abandoned', 'error_code' => $code, 'finished_at' => now()]);
        $delivery->update(['status' => $unknown || $delivery->attempts >= config('operational_email.max_attempts') ? 'failed' : 'pending',
            'last_error' => $code, 'lease_token' => null, 'locked_until' => null, 'dispatched_at' => null]);
    }

    public function claim(string $id): ?string
    {
        return DB::transaction(function () use ($id) {
            $delivery = EmailDelivery::lockForUpdate()->find($id);
            if (! config('operational_email.enabled') || ! $delivery || in_array($delivery->status, ['sent', 'failed', 'cancelled'], true)
                || $delivery->available_at->isFuture() || ($delivery->status === 'processing' && $delivery->locked_until?->isFuture())) {
                return null;
            }
            if ($delivery->status === 'processing') {
                $this->recover($delivery);
                if ($delivery->status === 'failed') {
                    return null;
                }
            }
            if ($delivery->attempts >= max(1, (int) config('operational_email.max_attempts'))) {
                $delivery->update(['status' => 'failed', 'last_error' => 'attempts_exhausted']);

                return null;
            }
            $token = (string) Str::uuid();
            $delivery->update(['status' => 'processing', 'lease_token' => $token, 'locked_until' => now()->addSeconds(max(120, (int) config('operational_email.lease_seconds'))),
                'transmitting_at' => null, 'attempts' => $delivery->attempts + 1, 'total_attempts' => $delivery->total_attempts + 1]);
            EmailDeliveryAttempt::create(['id' => (string) Str::uuid(), 'email_delivery_id' => $delivery->id, 'number' => $delivery->total_attempts,
                'status' => 'preparing', 'performed_by' => $delivery->retried_by, 'started_at' => now()]);

            return $token;
        });
    }

    private function owned(string $id, string $token): ?EmailDelivery
    {
        return EmailDelivery::whereKey($id)->where('status', 'processing')->where('lease_token', $token)->lockForUpdate()->first();
    }

    private function authorize(string $id, string $token, bool $handoff): ?array
    {
        return DB::transaction(function () use ($id, $token, $handoff) {
            $delivery = $this->owned($id, $token);
            if (! $delivery) {
                return null;
            }
            $payload = app(EmailAuthorization::class)->resolve($delivery);
            if (! $payload) {
                $this->finishLocked($delivery, 'cancelled', 'authorization_or_preferences');

                return null;
            }
            if ($handoff) {
                $delivery->update(['transmitting_at' => now()]);
                $delivery->deliveryAttempts()->where('number', $delivery->total_attempts)->update(['status' => 'transmitting']);
            }

            return [...$payload, 'event' => $delivery->event_type];
        }, 3);
    }

    private function finishLocked(EmailDelivery $delivery, string $status, ?string $code): void
    {
        $delivery->deliveryAttempts()->where('number', $delivery->total_attempts)->update(['status' => $code === 'smtp_outcome_unknown' ? 'unknown' : ($status === 'pending' ? 'failed' : $status),
            'error_code' => $code, 'finished_at' => now()]);
        $delivery->update(['status' => $status, 'last_error' => $code, 'sent_at' => $status === 'sent' ? now() : null,
            'lease_token' => null, 'locked_until' => null]);
    }

    public function process(string $id): void
    {
        if (DB::transactionLevel() !== 0) {
            throw new \LogicException('Email processing must run outside business transactions.');
        }
        $token = $this->claim($id);
        if ($token === null) {
            return;
        }
        $handedOff = false;
        try {
            if (! $this->authorize($id, $token, false)) {
                return;
            }
            $mailer = app(OperationalMailer::class);
            $mailer->prepare();
            $payload = $this->authorize($id, $token, true);
            if (! $payload) {
                return;
            }
            $handedOff = true;
            $accepted = $mailer->transmit($payload['email'], new OperationalEventMail($id, $payload['event'], $payload['url']));
            DB::transaction(function () use ($id, $token, $accepted) {
                if ($delivery = $this->owned($id, $token)) {
                    $this->finishLocked($delivery, $accepted ? 'sent' : 'cancelled', $accepted ? null : 'mail_suppressed');
                }
            });
        } catch (\Throwable) {
            $code = $handedOff ? 'smtp_outcome_unknown' : 'preparation_failed';
            DB::transaction(function () use ($id, $token, $handedOff, $code) {
                $delivery = $this->owned($id, $token);
                if (! $delivery) {
                    return;
                }
                $failed = $handedOff || $delivery->attempts >= max(1, (int) config('operational_email.max_attempts'));
                $this->finishLocked($delivery, $failed ? 'failed' : 'pending', $code);
                if (! $failed) {
                    $backoff = config('operational_email.backoff', [30, 120, 600, 1800]);
                    $delivery->update(['available_at' => now()->addSeconds(max(1, (int) ($backoff[min($delivery->attempts - 1, count($backoff) - 1)] ?? 60))), 'dispatched_at' => null]);
                }
            });
            Log::warning('Operational email attempt failed.', ['delivery_id' => $id, 'reason' => $code]);
        }
    }

    public function retry(string $id, User $actor, bool $acknowledgeUnknown = false): void
    {
        DB::transaction(function () use ($id, $actor, $acknowledgeUnknown) {
            $actor = User::with('employee')->lockForUpdate()->findOrFail($actor->id);
            abort_unless($actor->role === UserRole::Admin && $actor->canAccessSystem(), 403);
            $delivery = EmailDelivery::lockForUpdate()->findOrFail($id);
            abort_unless($delivery->status === 'failed', 409);
            abort_if($delivery->last_error === 'smtp_outcome_unknown' && ! $acknowledgeUnknown, 409);
            DB::table('email_delivery_actions')->insert(['id' => (string) Str::uuid(), 'email_delivery_id' => $id, 'actor_id' => $actor->id,
                'action' => 'retry', 'duplicate_risk_acknowledged' => $acknowledgeUnknown, 'created_at' => now()]);
            $delivery->update(['status' => 'pending', 'attempts' => 0, 'available_at' => now(), 'dispatched_at' => null, 'transmitting_at' => null,
                'lease_token' => null, 'locked_until' => null, 'retry_count' => $delivery->retry_count + 1, 'retried_by' => $actor->id, 'retried_at' => now()]);
        });
    }
}
