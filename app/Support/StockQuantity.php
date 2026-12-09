<?php

namespace App\Support;

use App\Enums\UnitOfMeasure;
use Illuminate\Validation\ValidationException;

class StockQuantity
{
    public const MAX = 99999999999999;

    public static function milli(mixed $value, ?UnitOfMeasure $unit = null, bool $allowZero = false): int
    {
        if ((! is_string($value) && ! is_int($value)) || ! preg_match('/^\d{1,11}(?:[.,]\d{1,3})?$/D', (string) $value)) {
            throw ValidationException::withMessages(['quantity' => 'Informe uma quantidade válida, sem separador de milhares e com até três casas decimais.']);
        }
        [$whole,$fraction] = array_pad(explode('.', str_replace(',', '.', (string) $value)), 2, '');
        $milli = (int) $whole * 1000 + (int) str_pad($fraction, 3, '0');
        if ($milli > self::MAX || (! $allowZero && $milli === 0) || ($unit && in_array($unit, [UnitOfMeasure::Unit, UnitOfMeasure::Piece, UnitOfMeasure::Kit], true) && $milli % 1000 !== 0)) {
            throw ValidationException::withMessages(['quantity' => 'A quantidade deve ser positiva, respeitar o limite e ser inteira para UN, PC e KIT.']);
        }

        return $milli;
    }

    public static function decimal(int $milli): string
    {
        return intdiv($milli, 1000).'.'.str_pad((string) ($milli % 1000), 3, '0', STR_PAD_LEFT);
    }

    public static function label(?string $decimal): string
    {
        return $decimal === null ? 'Não configurado' : str_replace('.', ',', $decimal);
    }
}
