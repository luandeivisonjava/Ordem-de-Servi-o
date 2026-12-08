<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class EquipmentCategoryFactory extends Factory
{
    public function definition(): array
    {
        $name = 'Categoria '.Str::uuid();

        return ['name' => $name, 'slug' => Str::slug($name), 'icon' => 'box', 'status' => 'active'];
    }
}
