<?php

namespace App\Enums;

enum EquipmentVoltage: string
{
    case V110 = '110v';
    case V127 = '127v';
    case V220 = '220v';
    case Dual = 'dual';
    case NotApplicable = 'not_applicable';

    public function label(): string
    {
        return match ($this) {
            self::V110 => '110V', self::V127 => '127V', self::V220 => '220V', self::Dual => 'Bivolt', self::NotApplicable => 'Não aplicável'
        };
    }
}
