<?php

namespace App\Support;

class CustomerData
{
    public static function states(): array
    {
        $states = ['AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA', 'PB', 'PR', 'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO'];

        return array_combine($states, $states);
    }

    public static function normalize(array $data): array
    {
        foreach (['document', 'phone', 'whatsapp', 'zip_code'] as $field) {
            if (isset($data[$field]) && is_string($data[$field])) {
                $data[$field] = strtoupper(preg_replace('/[.\\-\\/()\\s]/', '', $data[$field]));
                if ($data[$field] === '') {
                    $data[$field] = null;
                }
            }
        }
        foreach (['email', 'state'] as $field) {
            if (isset($data[$field]) && is_string($data[$field])) {
                $data[$field] = $field === 'email' ? mb_strtolower(trim($data[$field])) : strtoupper(trim($data[$field]));
            }
        }

        return $data;
    }

    public static function phoneRules(bool $required = false): array
    {
        return [$required ? 'required' : 'nullable', 'string', 'regex:/^[1-9]{2}(?:[2-5][0-9]{7}|9[0-9]{8})$/'];
    }
}
