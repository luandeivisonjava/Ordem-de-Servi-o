<?php

namespace App\Enums;

enum CustomerStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';

    public function label(): string
    {
        return $this === self::Active ? 'Ativo' : 'Inativo';
    }
}
