<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class CustomerFactory extends Factory
{
    // Callers must pass merchant_id.
    public function definition(): array
    {
        return [
            'external_id' => 'cust_'.Str::lower(Str::random(10)),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
        ];
    }
}