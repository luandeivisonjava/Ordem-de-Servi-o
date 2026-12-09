<?php

namespace App\Services\Auth;

use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Mail\Transport\LogTransport;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Psr\Log\NullLogger;
use Symfony\Component\Mailer\Transport\FailoverTransport;
use Symfony\Component\Mailer\Transport\RoundRobinTransport;
use Symfony\Component\Mailer\Transport\TransportInterface;

class PasswordResetMailer
{
    public const NAME = 'password_reset';

    private const LEAVES = ['smtp', 'sendmail', 'ses', 'ses-v2', 'postmark', 'resend', 'mailgun'];

    public function assertSafe(): void
    {
        try {
            if (config('mail.driver') || config('mail.mailers.'.self::NAME.'.transport') !== 'secure_password_reset') {
                throw new \RuntimeException;
            }
            $this->configuration($this->source());
        } catch (\Throwable) {
            throw ValidationException::withMessages(['email' => 'A recuperação de senha requer uma configuração segura de e-mail, sem transportes de log ou armazenamento.']);
        }
    }

    public function prepare(): void
    {
        $this->assertSafe();
        // Rebuild only the dedicated mailer; other modules keep their mailers and failover.
        Mail::purge(self::NAME);
    }

    public function transport(): TransportInterface
    {
        $this->assertSafe();

        return $this->build($this->configuration($this->source()));
    }

    private function source(): string
    {
        $source = config('mail.password_reset_source') ?? config('mail.default');
        if (! is_string($source) || $source === '' || $source === self::NAME) {
            throw new \RuntimeException;
        }

        return $source;
    }

    private function configuration(string $name, array $path = []): array
    {
        if (count($path) >= 20 || in_array($name, $path, true) || $name === self::NAME) {
            throw new \RuntimeException;
        }
        $config = config('mail.mailers.'.$name);
        if (! is_array($config)) {
            throw new \RuntimeException;
        }
        // Match Laravel's effective transport, including URL overrides and aliases.
        if (isset($config['url'])) {
            $config = array_merge($config, (new ConfigurationUrlParser)->parseConfiguration($config));
            $config['transport'] = $config['driver'] ?? null;
            unset($config['driver']);
        }
        $driver = $config['transport'] ?? null;
        if (in_array($driver, ['failover', 'roundrobin'], true)) {
            if (! isset($config['mailers']) || ! is_array($config['mailers']) || ! array_is_list($config['mailers']) || $config['mailers'] === []) {
                throw new \RuntimeException;
            }
            $children = [];
            foreach ($config['mailers'] as $child) {
                if (! is_string($child) || $child === '') {
                    throw new \RuntimeException;
                }
                $children[] = $this->configuration($child, [...$path, $name]);
            }
            $retry = $config['retry_after'] ?? 60;
            if (! is_int($retry) || $retry < 0) {
                throw new \RuntimeException;
            }

            return ['transport' => $driver, 'children' => $children, 'retry_after' => $retry];
        }
        if (! in_array($driver, self::LEAVES, true)) {
            throw new \RuntimeException;
        }

        return $config;
    }

    private function build(array $config): TransportInterface
    {
        if (isset($config['children'])) {
            $children = array_map(fn ($child) => $this->build($child), $config['children']);

            // Symfony's composite logger can include SMTP exception/debug contents.
            return $config['transport'] === 'failover'
                ? new FailoverTransport($children, $config['retry_after'], new NullLogger)
                : new RoundRobinTransport($children, $config['retry_after'], new NullLogger);
        }
        $transport = Mail::createSymfonyTransport($config);
        if ($transport instanceof LogTransport || $transport instanceof ArrayTransport || $transport instanceof RoundRobinTransport) {
            throw new \RuntimeException('Unsafe password reset transport.');
        }

        return $transport;
    }
}
