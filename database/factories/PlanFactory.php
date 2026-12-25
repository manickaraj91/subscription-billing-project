<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class PlanFactory extends Factory
{
    // Callers must pass merchant_id.
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('plan-???-##'),
            'name' => fake()->words(2, true),
            'currency' => 'USD',
            'base_price' => fake()->randomElement(['29.00', '99.00', '299.00']),
            'billing_interval' => 'monthly',
            'included_units' => fake()->randomElement([1000, 10000, 100000]),
            'overage_unit_price' => '0.0500',
            'is_active' => true,
        ];
    }
}