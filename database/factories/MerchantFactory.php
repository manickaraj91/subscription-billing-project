<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class MerchantFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'slug' => fake()->unique()->slug(),
            // 'sb_test_' (8 chars) + 8 random chars = 16, matching the column length.
            'api_key_prefix' => 'sb_test_'.Str::lower(Str::random(8)),
            'api_key_hash' => hash('sha256', Str::random(40)),
            'status' => 'active',
        ];
    }
}