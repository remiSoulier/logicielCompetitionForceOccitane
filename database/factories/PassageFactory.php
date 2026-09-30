<?php

namespace Database\Factories;

use App\Models\Athlete;
use App\Models\Passage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Passage>
 */
class PassageFactory extends Factory
{
    public function definition(): array
    {
        return [
            'athlete_id' => Athlete::factory(),
            'repetitions' => 0,
            'statut' => 'en_attente',
        ];
    }
}
