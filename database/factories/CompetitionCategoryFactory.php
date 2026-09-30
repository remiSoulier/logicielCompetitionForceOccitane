<?php

namespace Database\Factories;

use App\Models\AgeCategory;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\WeightCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompetitionCategory>
 */
class CompetitionCategoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'competition_id' => Competition::factory(),
            'weight_category_id' => WeightCategory::factory(),
            'age_category_id' => AgeCategory::factory(),
            'charge' => fake()->randomElement([50, 60, 70, 80, 90, 100, 102.5, 110]),
            'ordre' => 0,
        ];
    }
}
