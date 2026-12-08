<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\EquipmentCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

class EquipmentFactory extends Factory
{
    public function definition(): array
    {
        return ['customer_id' => Customer::factory(), 'equipment_category_id' => EquipmentCategory::factory(), 'name' => 'Equipamento de teste', 'status' => 'active'];
    }
}
