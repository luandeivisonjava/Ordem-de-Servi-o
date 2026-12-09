<?php

namespace App\Console\Commands;

use App\Services\Email\EmailDispatcher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class DispatchOperationalEmail extends Command
{
    protected $signature = 'emails:dispatch {--limit=100} {--recover-only : Recuperar leases sem publicar novos jobs}';

    protected $description = 'Enfileira e recupera e-mails operacionais sem enviar pelo terminal';

    public function handle(EmailDispatcher $dispatcher): int
    {
        if (! filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]])) {
            $this->error('Informe um limite de 1 a 1000.');

            return self::FAILURE;
        }
        if (! config('operational_email.enabled') && ! $this->option('recover-only')) {
            $this->info('Canal de e-mail operacional desabilitado. Nenhum envio foi enfileirado.');

            return self::SUCCESS;
        }
        try {
            $result = $dispatcher->dispatch((int) $this->option('limit'), (bool) $this->option('recover-only'));
            $this->info('Encontrados: '.$result['found'].'; publicados: '.$result['published'].'; falhas: '.$result['failed'].'; recuperados: '.$result['recovered'].'.');

            return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
        } catch (\Throwable) {
            Log::warning('Operational email dispatch unavailable.', ['reason' => 'dispatch_unavailable']);
            $this->error('Não foi possível processar a fila de e-mails. Consulte o diagnóstico sanitizado.');

            return self::FAILURE;
        }
    }
}
