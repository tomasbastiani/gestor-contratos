<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class CompanyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Inmobiliaria '.fake()->unique()->lastName(),
            'timezone' => 'America/Argentina/Buenos_Aires',
            'ai_enabled' => false,
        ];
    }
}
