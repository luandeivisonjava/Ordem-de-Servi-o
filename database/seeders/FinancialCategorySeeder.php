<?php

namespace Database\Seeders;

use App\Models\FinancialCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class FinancialCategorySeeder extends Seeder
{
    public function run(): void
    {
        foreach (['receivable' => ['Serviços de manutenção', 'Venda de produtos', 'Serviços adicionais', 'Outros recebimentos'], 'payable' => ['Compra de peças', 'Fornecedores', 'Aluguel', 'Energia', 'Água', 'Internet', 'Salários', 'Transporte', 'Impostos', 'Outros custos']] as $type => $names) {
            foreach ($names as $name) {
                FinancialCategory::firstOrCreate(['type' => $type, 'name_key' => Str::slug($name)], ['name' => $name, 'is_active' => true]);
            }
        }
    }
}
