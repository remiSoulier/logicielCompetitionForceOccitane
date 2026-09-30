<?php

namespace Database\Factories;

use App\Models\Athlete;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Athlete>
 */
class AthleteFactory extends Factory
{
    public function definition(): array
    {
        return [
            'competition_id' => Competition::factory(),
            'competition_category_id' => CompetitionCategory::factory(),
            'nom' => fake()->lastName(),
            'prenom' => fake()->firstName(),
            'sexe' => fake()->randomElement(['M', 'F']),
            'date_naissance' => fake()->dateTimeBetween('-45 years', '-16 years')->format('Y-m-d'),
            'poids' => fake()->randomFloat(2, 55, 140),
            'club' => fake()->company(),
            'ordre_passage' => fake()->numberBetween(1, 200),
            'statut' => 'a_venir',
        ];
    }
}
