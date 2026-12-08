<?php

namespace Database\Seeders;

use App\Models\EquipmentCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class EquipmentCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['Máquina de lavar', 'washing-machine', 'layers', 'kg'],
            ['Geladeira', 'refrigerator', 'layers', 'l'],
            ['Freezer', 'freezer', 'layers', 'l'],
            ['Micro-ondas', 'microwave', 'layers', 'l'],
            ['Liquidificador', 'blender', 'layers', 'l'],
            ['Batedeira', 'mixer', 'layers', null],
            ['Cafeteira', 'coffee-maker', 'layers', 'l'],
            ['Air fryer', 'air-fryer', 'layers', 'l'],
            ['Aspirador de pó', 'vacuum-cleaner', 'layers', null],
            ['Ferro de passar', 'clothes-iron', 'layers', null],
            ['Ventilador', 'fan', 'layers', null],
            ['Ar-condicionado', 'air-conditioner', 'layers', 'btu'],
            ['Forno elétrico', 'electric-oven', 'layers', 'l'],
            ['Secadora', 'dryer', 'layers', 'kg'],
            ['Purificador de água', 'water-purifier', 'layers', null],
            ['Outros eletrodomésticos', 'other-appliances', 'layers', null],
            ['Televisão', 'television', 'device', null],
            ['Monitor', 'monitor', 'device', null],
            ['Celular', 'mobile-phone', 'device', null],
            ['Tablet', 'tablet', 'device', null],
            ['Notebook', 'notebook', 'device', null],
            ['Computador desktop', 'desktop-computer', 'device', null],
            ['Impressora', 'printer', 'device', null],
            ['Projetor', 'projector', 'device', null],
            ['Caixa de som', 'speaker', 'device', null],
            ['Home theater', 'home-theater', 'device', null],
            ['Outros eletrônicos', 'other-electronics', 'device', null],
            ['Equipamento industrial', 'industrial-equipment', 'tool', null],
            ['Equipamento comercial', 'commercial-equipment', 'box', null],
            ['Equipamento eletrônico em geral', 'general-electronic-equipment', 'device', null],
            ['Outros', 'other-equipment', 'box', null],
        ];
        foreach ($categories as [$name,$slug,$icon,$unit]) {
            // Preserve administrator edits, including inactive status, on subsequent runs.
            if (EquipmentCategory::where('slug', $slug)->orWhere('name_key', Str::slug($name))->exists()) {
                continue;
            }
            EquipmentCategory::create(['name' => $name, 'slug' => $slug, 'icon' => $icon, 'capacity_unit' => $unit, 'status' => 'active']);
        }
    }
}
