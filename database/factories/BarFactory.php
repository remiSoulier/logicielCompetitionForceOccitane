<?php

namespace Database\Factories;

use App\Models\Bar;
use App\Models\Competition;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Bar>
 */
class BarFactory extends Factory
{
    public function definition(): array
    {
        return [
            'competition_id' => Competition::factory(),
            'sexe' => fake()->randomElement(['M', 'F']),
            'charge' => fake()->randomElement([40, 50, 60, 70, 80, 90, 100, 102.5, 110, 120]),
            'ordre' => 0,
        ];
    }
}
