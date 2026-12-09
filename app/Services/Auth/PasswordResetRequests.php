<?php

namespace App\Services\Auth;

use App\Models\TeamHistory;
use App\Models\User;
use Illuminate\Auth\Events\PasswordResetLinkSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class PasswordResetRequests
{
    public function __construct(private PasswordResetMailer $mailer) {}

    public function request(User $target, ?User $actor, string $reason): bool
    {
        $this->mailer->prepare();
        $requestId = (string) Str::uuid();
        try {
            // This transaction commits the intent before token creation and external delivery.
            DB::transaction(fn () => $this->record($target, $actor, 'requested', $reason, $requestId));
        } catch (\Throwable) {
            $this->diagnostic($requestId, 'initial_audit_failed');

            return false;
        }
        $token = null;
        $accepted = false;
        try {
            return DB::transaction(function () use ($target, $actor, $requestId, &$token, &$accepted) {
                // All application reset paths use this lock, including the public form.
                $current = User::with('employee')->lockForUpdate()->findOrFail($target->id);
                if (! $current->canAccessSystem() || $current->email !== $target->email) {
                    throw new \RuntimeException;
                }
                $status = Password::broker()->sendResetLink(['email' => $current->email], function ($user, #[\SensitiveParameter] $createdToken) use (&$token, &$accepted) {
                    $token = $createdToken;
                    $user->sendPasswordResetNotification($createdToken);
                    $accepted = true;
                    event(new PasswordResetLinkSent($user));
                });
                if ($status !== Password::ResetLinkSent) {
                    $this->record($current, $actor, 'failed', 'Solicitação não enviada; conta indisponível ou limite de solicitações.', $requestId, ['delivery' => 'not_started']);

                    return false;
                }
                $this->record($current, $actor, 'sent', 'Mensagem de redefinição aceita pelo transporte configurado.', $requestId, ['delivery' => 'accepted']);

                return true;
            });
        } catch (\Throwable) {
            // SQL rollback cannot undo mail delivery. It does invalidate the new database token.
            // Conditional compensation also covers a commit whose outcome was ambiguous.
            $invalidated = $this->invalidate($target, $token, $requestId);
            try {
                DB::transaction(fn () => $this->record($target, $actor, 'failed', 'Não foi possível concluir o envio e seu registro.', $requestId,
                    ['delivery' => $accepted ? 'accepted_but_result_failed' : 'not_confirmed', 'token_invalidated' => $invalidated]));
            } catch (\Throwable) {
                // The committed intent remains pending for reconciliation if storage is unavailable.
                $this->diagnostic($requestId, 'result_audit_unavailable');
            }

            return false;
        } finally {
            unset($token);
        }
    }

    private function invalidate(User $target, #[\SensitiveParameter] ?string $token, string $requestId): bool
    {
        if ($token === null) {
            return true;
        }
        try {
            return DB::transaction(function () use ($target, $token) {
                $current = User::lockForUpdate()->find($target->id);
                if ($current && Password::broker()->tokenExists($target, $token)) {
                    // Never delete a newer token created by another request.
                    Password::broker()->deleteToken($target);
                }

                return true;
            });
        } catch (\Throwable) {
            $this->diagnostic($requestId, 'token_cleanup_unavailable');

            return false;
        }
    }

    private function record(User $target, ?User $actor, string $state, string $reason, string $requestId, array $outcome = []): void
    {
        TeamHistory::create(['user_id' => $target->id, 'performed_by' => $actor?->id, 'event' => 'password_reset_'.($state === 'requested' ? 'requested' : $state),
            'reason' => $reason, 'snapshot' => ['request_id' => $requestId, 'source' => $actor ? 'admin' : 'public', 'state' => $state, ...$outcome], 'created_at' => now()]);
    }

    private function diagnostic(string $requestId, string $state): void
    {
        // Deliberately exclude exceptions, credentials, notification content and token derivatives.
        Log::error('Password reset operation incomplete.', ['request_id' => $requestId, 'state' => $state]);
    }
}
