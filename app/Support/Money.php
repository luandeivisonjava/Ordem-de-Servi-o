<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

class Money
{
    public const MAX = 99999999999999;

    public static function cents(mixed $value): int
    {
        if ((! is_string($value) && ! is_int($value)) || ! preg_match('/^\d{1,12}(?:[.,]\d{1,2})?$/D', (string) $value)) {
            throw ValidationException::withMessages(['amount' => 'Informe um valor válido, sem separador de milhar e com até duas casas decimais.']);
        }
        [$whole, $fraction] = array_pad(explode('.', str_replace(',', '.', (string) $value)), 2, '');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }

    public static function format(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $digits = (string) intdiv(abs($cents), 100);
        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $digits);

        return $sign.'R$ '.$whole.','.str_pad((string) (abs($cents) % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function integer(mixed $value): int
    {
        $digits = ltrim((string) $value, '-');
        if (! preg_match('/^-?\d+$/D', (string) $value) || strlen($digits) > strlen((string) PHP_INT_MAX) || (strlen($digits) === strlen((string) PHP_INT_MAX) && strcmp($digits, (string) PHP_INT_MAX) > 0)) {
            throw ValidationException::withMessages(['finance' => 'O total excede a capacidade de cálculo inteiro. Restrinja o período.']);
        }

        return (int) $value;
    }

    public static function sum(iterable $values): int
    {
        $total = 0;
        foreach ($values as $value) {
            $amount = self::integer($value);
            if (($amount > 0 && $total > PHP_INT_MAX - $amount) || ($amount < 0 && $total < -PHP_INT_MAX - $amount)) {
                throw ValidationException::withMessages(['finance' => 'O total excede a capacidade de cálculo inteiro. Restrinja o período.']);
            }
            $total += $amount;
        }

        return $total;
    }
}
