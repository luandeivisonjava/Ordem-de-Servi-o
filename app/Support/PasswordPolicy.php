<?php

namespace App\Support;

class PasswordPolicy
{
    public const DESCRIPTION = 'Use pelo menos 12 caracteres, com letras maiúsculas, minúsculas, números e símbolos. Limite de 72 bytes.';

    public static function rules(): array
    {
        return ['required', 'string', 'min:12', 'max:72', 'regex:/[a-z]/', 'regex:/[A-Z]/', 'regex:/[0-9]/', 'regex:/[^a-zA-Z0-9\\s]/', 'confirmed', function (string $attribute, mixed $value, \Closure $fail) {
            if (is_string($value) && strlen($value) > 72) {
                $fail('A senha deve ter no máximo 72 bytes.');
            }
        }];
    }
}
