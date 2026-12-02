<?php

namespace Database\Factories;

use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

class PropertyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'type' => 'vivienda',
            'address_line' => 'Calle Ficticia '.fake()->numberBetween(100, 9999),
            'unit' => fake()->optional()->bothify('#° ?'),
            'city' => 'Ciudad Ejemplo',
            'province' => 'Provincia Ejemplo',
        ];
    }
}
