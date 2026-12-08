<?php

namespace App\Support;

class EquipmentFields
{
    public static function capacityUnits(): array
    {
        return ['kg' => 'kg', 'l' => 'Litros', 'btu' => 'BTU', 'other' => 'Outra (detalhar nas especificações)'];
    }

    public static function icons(): array
    {
        return ['box' => 'Equipamento geral', 'device' => 'Tela / eletrônico', 'tool' => 'Ferramenta / industrial', 'layers' => 'Eletrodoméstico'];
    }

    public static function literalSearch(string $value): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value).'%';
    }
}
