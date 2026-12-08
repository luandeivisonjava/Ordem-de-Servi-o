<?php

namespace App\Enums;

enum CustomerType: string
{
    case Individual = 'individual';
    case Company = 'company';

    public function label(): string
    {
        return $this === self::Individual ? 'Pessoa física' : 'Pessoa jurídica';
    }

    public static function fromDocument(?string $document): self
    {
        return strlen($document ?? '') === 14 ? self::Company : self::Individual;
    }
}
