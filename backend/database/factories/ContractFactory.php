<?php

namespace Database\Factories;

use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

class ContractFactory extends Factory
{
    public function definition(): array
    {
        $start = now()->startOfMonth()->subMonths(3);

        return [
            'company_id' => Company::factory(),
            'relation' => 'original',
            'contract_type' => 'vivienda',
            'status' => 'draft',
            'start_date' => $start->toDateString(),
            'end_date' => $start->copy()->addMonths(24)->subDay()->toDateString(),
            'duration_months' => 24,
            'rent_amount' => '500000.00',
            'rent_currency' => 'ARS',
            'payment_day' => 10,
            'adjustment_type' => 'none',
        ];
    }
}
