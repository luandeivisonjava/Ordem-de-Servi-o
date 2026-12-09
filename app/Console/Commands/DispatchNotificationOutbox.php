<?php

namespace App\Console\Commands;

use App\Services\Notifications\OutboxDispatcher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class DispatchNotificationOutbox extends Command
{
    protected $signature = 'notifications:dispatch {--limit= : Máximo de eventos por execução}';

    protected $description = 'Enfileira notificações pendentes e recupera entregas abandonadas';

    public function handle(OutboxDispatcher $dispatcher): int
    {
        $limit = $this->option('limit') ?? config('notification_outbox.batch_size');
        if (! filter_var($limit, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]])) {
            $this->error('Informe um limite de 1 a 1000.');

            return self::FAILURE;
        }
        try {
            $result = $dispatcher->dispatchWithResult((int) $limit);
            if ($result['found'] === 0) {
                $this->info('Nenhum evento pendente disponível.');
            } else {
                $this->info('Eventos encontrados: '.$result['found'].'; publicados: '.$result['published'].'; falhas: '.$result['failed'].'.');
            }
            if ($result['failed'] > 0) {
                $this->error('Falha na publicação de eventos na fila. Os eventos permanecem recuperáveis na Outbox.');

                return self::FAILURE;
            }

            return self::SUCCESS;
        } catch (\Throwable) {
            Log::warning('Internal notification dispatcher unavailable.', ['reason' => 'dispatch_unavailable']);
            $this->error('Não foi possível enfileirar os eventos. Verifique a configuração da fila e os logs sanitizados.');

            return self::FAILURE;
        }
    }
}
