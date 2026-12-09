<?php

namespace App\Enums;

enum ServiceOrderType: string
{
    case Repair = 'repair';
    case Maintenance = 'maintenance';
    case Diagnosis = 'diagnosis';
    case Warranty = 'warranty';
    case Other = 'other';

    public function label(): string
    {
        return self::options()[$this->value];
    }

    public static function options(): array
    {
        return ['repair' => 'Reparo', 'maintenance' => 'Manutenção preventiva', 'diagnosis' => 'Diagnóstico', 'warranty' => 'Garantia', 'other' => 'Outros'];
    }
}
