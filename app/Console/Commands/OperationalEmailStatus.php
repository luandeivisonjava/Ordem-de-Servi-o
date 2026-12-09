<?php

namespace App\Console\Commands;

use App\Models\EmailDelivery;
use Illuminate\Console\Command;

class OperationalEmailStatus extends Command
{
    protected $signature = 'emails:status {--failed}';

    protected $description = 'Consulta contagens e até 50 falhas de e-mail sem endereços ou conteúdo';

    public function handle(): int
    {
        try {
            $counts = EmailDelivery::select('status')->selectRaw('COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');
            foreach (['pending', 'processing', 'sent', 'failed', 'cancelled'] as $status) {
                $this->line($status.': '.($counts[$status] ?? 0));
            }
            if ($this->option('failed')) {
                $this->table(['Entrega', 'Evento', 'Tentativas', 'Total', 'Código'], EmailDelivery::where('status', 'failed')->orderBy('updated_at')->limit(50)->get(['id', 'event_type', 'attempts', 'total_attempts', 'last_error'])->toArray());
            }

            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Não foi possível consultar a fila de e-mails.');

            return self::FAILURE;
        }
    }
}
