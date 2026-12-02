<?php

namespace Database\Factories;

use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

class PartyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'kind' => 'person',
            'full_name' => fake()->firstName().' '.fake()->lastName(),
            'document_type' => 'DNI',
            'document_number' => (string) fake()->unique()->numberBetween(20000000, 45000000),
        ];
    }
}
