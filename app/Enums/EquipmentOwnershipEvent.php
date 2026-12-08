<?php

namespace App\Enums;

enum EquipmentOwnershipEvent: string
{
    case InitialRegistration = 'initial_registration';
    case Transfer = 'transfer';

    public function label(): string
    {
        return $this === self::InitialRegistration ? 'Registro inicial' : 'Transferência';
    }
}
