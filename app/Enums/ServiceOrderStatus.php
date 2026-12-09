<?php

namespace App\Enums;

enum ServiceOrderStatus: string
{
    case Open = 'open';
    case Received = 'received';
    case UnderEvaluation = 'under_evaluation';
    case AwaitingApproval = 'awaiting_approval';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case InProgress = 'in_progress';
    case QualityCheck = 'quality_check';
    case Completed = 'completed';
    case ReadyForDelivery = 'ready_for_delivery';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Aberta', self::Received => 'Equipamento recebido',
            self::UnderEvaluation => 'Em avaliação técnica', self::AwaitingApproval => 'Aguardando aprovação',
            self::Approved => 'Orçamento aprovado', self::Rejected => 'Orçamento rejeitado',
            self::InProgress => 'Em execução', self::QualityCheck => 'Controle de qualidade',
            self::Completed => 'Concluída', self::ReadyForDelivery => 'Pronta para retirada',
            self::Delivered => 'Entregue', self::Cancelled => 'Cancelada',
        };
    }

    public static function options(): array
    {
        return array_column(array_map(fn ($status) => ['value' => $status->value, 'label' => $status->label()], self::cases()), 'label', 'value');
    }
}
