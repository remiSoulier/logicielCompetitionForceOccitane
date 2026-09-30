<?php

namespace Database\Factories;

use App\Models\AgeCategory;
use App\Models\Competition;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AgeCategory>
 */
class AgeCategoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'competition_id' => Competition::factory(),
            'nom' => fake()->randomElement(['Cadet', 'Junior', 'Senior', 'Master']),
            'age_min' => 18,
            'age_max' => 23,
            'ordre' => 0,
        ];
    }
}
