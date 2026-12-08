<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class BrazilianDocument implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match('/^(?:[0-9]{11}|[A-Z0-9]{12}[0-9]{2})$/', $value) || preg_match('/^(.)\\1+$/', $value)) {
            $fail('Informe um CPF ou CNPJ válido.');

            return;
        }

        $length = strlen($value);
        $baseLength = $length === 11 ? 9 : 12;

        for ($digit = 0; $digit < 2; $digit++) {
            $size = $baseLength + $digit;
            $sum = 0;
            for ($index = 0; $index < $size; $index++) {
                $weight = $length === 11 ? $size + 1 - $index : (($size - 1 - $index) % 8) + 2;
                $sum += (ord($value[$index]) - 48) * $weight;
            }
            $remainder = $sum % 11;
            $expected = $remainder < 2 ? 0 : 11 - $remainder;
            if ((int) $value[$size] !== $expected) {
                $fail('Informe um CPF ou CNPJ válido.');

                return;
            }
        }
    }
}
