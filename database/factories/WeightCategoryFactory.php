<?php

namespace Database\Factories;

use App\Models\Competition;
use App\Models\WeightCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WeightCategory>
 */
class WeightCategoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'competition_id' => Competition::factory(),
            'sexe' => fake()->randomElement(['M', 'F']),
            'nom' => '-'.fake()->randomElement([60, 70, 80, 90, 100]).' kg',
            'poids_min' => null,
            'poids_max' => 100,
            'ordre' => 0,
        ];
    }
}
