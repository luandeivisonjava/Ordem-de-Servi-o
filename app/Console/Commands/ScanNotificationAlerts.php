<?php

namespace App\Console\Commands;

use App\Services\Notifications\OutboxAlerts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ScanNotificationAlerts extends Command
{
    protected $signature = 'notifications:scan';

    protected $description = 'Registra alertas internos de vencimento e estoque mínimo';

    public function handle(OutboxAlerts $alerts): int
    {
        try {
            $this->info('Entregas registradas: '.$alerts->scan());

            return self::SUCCESS;
        } catch (\Throwable) {
            Log::warning('Internal notification scan failed.', ['reason' => 'scan_unavailable']);
            $this->error('Não foi possível concluir a verificação. Consulte os logs sanitizados.');

            return self::FAILURE;
        }
    }
}
