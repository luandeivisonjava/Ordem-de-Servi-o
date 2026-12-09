<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Notifications\OutboxProcessor;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class RetryNotificationOutbox extends Command
{
    protected $signature = 'notifications:retry {id} {--actor= : ID do administrador responsável} {--confirm : Confirmar reprocessamento}';

    protected $description = 'Reabre um evento falho com autorização administrativa e auditoria';

    public function handle(OutboxProcessor $processor): int
    {
        if (! $this->option('confirm') || ! Str::isUuid($this->argument('id')) || ! ctype_digit((string) $this->option('actor'))) {
            $this->error('Informe evento UUID, administrador e --confirm.');

            return self::FAILURE;
        }
        try {
            $actor = User::findOrFail($this->option('actor'));
            $processor->retry($this->argument('id'), $actor);
            $this->info('Evento reaberto. Execute o dispatcher para enfileirar.');

            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Reprocessamento negado ou indisponível. Exige administrador ativo e evento falho.');

            return self::FAILURE;
        }
    }
}
