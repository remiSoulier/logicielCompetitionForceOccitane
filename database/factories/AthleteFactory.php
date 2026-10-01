<?php

namespace Database\Factories;

use App\Models\Athlete;
use App\Models\Bar;
use App\Models\Competition;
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
            'nom' => fake()->lastName(),
            'prenom' => fake()->firstName(),
            'sexe' => fake()->randomElement(['M', 'F']),
            'date_naissance' => fake()->dateTimeBetween('-45 years', '-16 years')->format('Y-m-d'),
            'poids' => fake()->randomFloat(2, 55, 140),
            'club' => fake()->company(),
            'ordre_passage' => fake()->numberBetween(1, 200),
            'statut' => 'a_venir',
            // A bar of the athlete's own competition and sex.
            'bar_id' => fn (array $attributes) => Bar::firstOrCreate([
                'competition_id' => $attributes['competition_id'],
                'sexe' => $attributes['sexe'],
                'charge' => 100,
            ])->id,
        ];
    }
}
