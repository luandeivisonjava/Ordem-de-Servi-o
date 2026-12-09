<?php

namespace App\Enums;

enum UnitOfMeasure: string
{
    case Unit = 'UN';
    case Piece = 'PC';
    case Kit = 'KIT';
    case Meter = 'M';
    case Centimeter = 'CM';
    case Liter = 'L';
    case Milliliter = 'ML';
    case Kilogram = 'KG';
    case Gram = 'G';

    public static function options(): array
    {
        return ['UN' => 'UN — Unidade', 'PC' => 'PC — Peça', 'KIT' => 'KIT — Kit', 'M' => 'M — Metro', 'CM' => 'CM — Centímetro', 'L' => 'L — Litro', 'ML' => 'ML — Mililitro', 'KG' => 'KG — Quilograma', 'G' => 'G — Grama'];
    }

    public function label(): string
    {
        return self::options()[$this->value];
    }
}
