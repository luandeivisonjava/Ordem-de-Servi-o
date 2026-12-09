<?php

namespace App\Console\Commands;

use App\Models\NotificationOutbox;
use Illuminate\Console\Command;

class NotificationOutboxStatus extends Command
{
    protected $signature = 'notifications:status {--failed : Listar até 50 eventos com falha}';

    protected $description = 'Mostra contagens e diagnóstico sanitizado da outbox';

    public function handle(): int
    {
        $counts = NotificationOutbox::select('status')->selectRaw('COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');
        foreach (['pending', 'processing', 'processed', 'failed'] as $status) {
            $this->line($status.': '.($counts[$status] ?? 0));
        }
        if ($this->option('failed')) {
            $rows = NotificationOutbox::where('status', 'failed')->orderBy('updated_at')->orderBy('id')->limit(50)->get(['id', 'event_type', 'attempts', 'total_attempts', 'last_error']);
            $this->table(['Evento', 'Tipo', 'Tentativas', 'Total', 'Código'], $rows->toArray());
        }

        return self::SUCCESS;
    }
}
