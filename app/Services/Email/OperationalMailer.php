<?php

namespace App\Services\Email;

use App\Mail\OperationalEventMail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Testing\Fakes\MailFake;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;

class OperationalMailer
{
    private function faked(): bool
    {
        return app()->environment('testing') && Mail::getFacadeRoot() instanceof MailFake;
    }

    public function prepare(): void
    {
        $config = config('mail.mailers.operational');
        if (! config('operational_email.enabled') || config('mail.driver') || ! is_array($config)
            || ($config['transport'] ?? null) !== 'smtp' || isset($config['url'])
            || ! in_array($config['scheme'] ?? '', ['smtp', 'smtps'], true) || ($config['require_tls'] ?? null) !== true
            || empty($config['host']) || ! filter_var(config('mail.from.address'), FILTER_VALIDATE_EMAIL)
            || (int) ($config['timeout'] ?? 0) < 1 || (int) $config['timeout'] > 20) {
            throw new \LogicException('Operational SMTP configuration unavailable.');
        }
        if ($this->faked()) {
            return;
        }
        // Only a dedicated SMTP transport, never the application's log/failover mailer.
        Mail::purge('operational');
        $transport = Mail::mailer('operational')->getSymfonyTransport();
        if (! $transport instanceof EsmtpTransport) {
            throw new \LogicException('Dedicated SMTP transport required.');
        }
        $transport->start(); // Connection/TLS/auth failures here precede any message transmission.
    }

    public function transmit(string $address, OperationalEventMail $message): bool
    {
        $result = Mail::mailer('operational')->to($address)->send($message);

        return $result !== null || $this->faked();
    }
}
