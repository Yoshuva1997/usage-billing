<?php

namespace Database\Factories;

use App\Models\Merchant;
use Illuminate\Database\Eloquent\Factories\Factory;

class PlanFactory extends Factory
{
    public function definition(): array
    {
        return [
            'merchant_id' => Merchant::factory(),
            'name' => fake()->unique()->word(),
            'billing_cycle' => 'monthly',
            'base_price_paise' => 300_000,
            'included_units' => 3_000,
            'overage_rate_micros' => 500_000,
        ];
    }
}
