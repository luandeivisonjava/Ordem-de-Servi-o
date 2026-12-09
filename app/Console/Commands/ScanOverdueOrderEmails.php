<?php

namespace App\Console\Commands;

use App\Services\Email\EmailRecorder;
use Illuminate\Console\Command;

class ScanOverdueOrderEmails extends Command
{
    protected $signature = 'emails:scan-overdue';

    protected $description = 'Observa prazos vencidos de ordens abertas e registra entregas idempotentes';

    public function handle(EmailRecorder $recorder): int
    {
        if (! config('operational_email.enabled')) {
            $this->info('Canal de e-mail operacional desabilitado.');

            return self::SUCCESS;
        }
        try {
            $this->info('Ordens observadas: '.$recorder->scan().'. A contagem inclui eventos já registrados.');

            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Não foi possível concluir a verificação de prazos.');

            return self::FAILURE;
        }
    }
}
