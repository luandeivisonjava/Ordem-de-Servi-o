<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Email\EmailProcessor;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class RetryOperationalEmail extends Command
{
    protected $signature = 'emails:retry {id} {--actor=} {--confirm} {--acknowledge-duplicate-risk}';

    protected $description = 'Reabre uma falha de e-mail com autorização administrativa e auditoria';

    public function handle(EmailProcessor $processor): int
    {
        if (! $this->option('confirm') || ! Str::isUuid($this->argument('id')) || ! ctype_digit((string) $this->option('actor'))) {
            $this->error('Informe UUID da entrega, --actor e --confirm.');

            return self::FAILURE;
        }
        try {
            $processor->retry($this->argument('id'), User::findOrFail($this->option('actor')), (bool) $this->option('acknowledge-duplicate-risk'));
            $this->info('Entrega reaberta e auditada. O dispatcher poderá enfileirar uma nova tentativa.');

            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Reprocessamento negado ou indisponível. Exige administrador ativo, falha e reconhecimento explícito do risco de duplicidade quando o resultado SMTP for incerto.');

            return self::FAILURE;
        }
    }
}
