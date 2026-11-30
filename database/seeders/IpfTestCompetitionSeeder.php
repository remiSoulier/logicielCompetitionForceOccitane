<?php

namespace Database\Seeders;

use App\Models\Competition;
use App\Services\CategoryService;
use Faker\Factory as Faker;

/**
 * Two IPF competitions to try things out, with fictitious athletes (no
 * real person): powerlifting (3 lifts, 14 athletes) and bench only (10
 * athletes). Can be run on the real database: it only adds competitions,
 * left « en préparation ».
 *
 *   php artisan db:seed --class=IpfTestCompetitionSeeder
 *
 * Everyone is weighed in (lot number, first attempts, rack heights) except
 * one athlete per competition, to try the weigh-in page. Two flights:
 * women, then men.
 */
class IpfTestCompetitionSeeder extends CompetitionSeeder
{
    private const CLUBS = ['Force Occitane', 'Montpellier Force', 'Nîmes Powerlifting', 'Béziers Barbell', 'Club fictif de Lunel'];

    public function run(): void
    {
        $this->seedCompetition('force_3', 'Test IPF 3 mouvements', ['F' => 6, 'M' => 8]);
        $this->seedCompetition('force_bench', 'Test IPF bench only', ['F' => 4, 'M' => 6]);
    }

    private function seedCompetition(string $format, string $name, array $counts): void
    {
        $faker = Faker::create('fr_FR');
        $faker->seed($format === 'force_3' ? 2027 : 2028);
        $date = now()->addMonth()->startOfDay();
        $number = Competition::where('nom', 'like', "{$name}%")->count() + 1;

        $competition = Competition::create([
            'nom' => $name.($number > 1 ? " {$number}" : ''),
            'date' => $date->toDateString(),
            'lieu' => 'Salle de test',
            'format' => $format,
            'mouvement' => 'bench',
            'nombre_arbitres' => 3,
            'statut' => 'preparation',
        ]);

        $this->seedCategories($competition);
        $categoryService = app(CategoryService::class);
        $lot = 0;
        $lots = range(1, array_sum($counts));
        shuffle($lots);

        foreach ($counts as $sexe => $count) {
            // One flight per sex, with all the categories of that sex.
            $flight = $competition->passageGroups()->create([
                'nom' => $sexe === 'F' ? 'Vague A — Femmes' : 'Vague B — Hommes',
                'ordre' => $sexe === 'F' ? 1 : 2,
            ]);

            for ($i = 0; $i < $count; $i++) {
                $bodyweight = $sexe === 'F' ? $faker->randomFloat(1, 50, 84) : $faker->randomFloat(1, 62, 118);
                $birthDate = $date->copy()->subYears($faker->randomElement([20, 24, 27, 31, 35, 42, 48]))->setMonth($faker->numberBetween(1, 12))->setDay($faker->numberBetween(1, 28));
                $detected = $categoryService->tryDetectCategory($bodyweight, $sexe, $birthDate, $competition);
                $weighed = $i !== 1;

                $athlete = $competition->athletes()->create([
                    'prenom' => $sexe === 'F' ? $faker->firstNameFemale() : $faker->firstNameMale(),
                    'nom' => $faker->lastName(),
                    'sexe' => $sexe,
                    'date_naissance' => $birthDate->toDateString(),
                    'club' => $faker->randomElement(self::CLUBS),
                    'poids' => $weighed ? $bodyweight : null,
                    'numero_tirage' => $lots[$lot++],
                    'weight_category_id' => $detected['weight_category']?->id,
                    'age_category_id' => $detected['age_category']?->id,
                    'passage_group_id' => $flight->id,
                    'hauteur_rack_squat' => $weighed && $format === 'force_3' ? (string) $faker->numberBetween(9, 15) : null,
                    'hauteur_securites_squat' => $weighed && $format === 'force_3' ? (string) $faker->numberBetween(5, 10) : null,
                    'hauteur_rack' => $weighed ? (string) $faker->numberBetween(3, 8) : null,
                    'hauteur_securites' => $weighed ? (string) $faker->numberBetween(1, 4) : null,
                    'ordre_passage' => $lot,
                    'statut' => 'a_venir',
                ]);

                if (! $weighed) {
                    continue;
                }

                // First attempts in proportion to bodyweight, rounded to 2.5 kg.
                $ratio = ($sexe === 'F' ? 1 : 1.35) * $faker->randomFloat(2, 0.85, 1.25);
                foreach (['squat' => 1.6, 'bench' => 1.0, 'deadlift' => 1.9] as $lift => $factor) {
                    if (! in_array($lift, $competition->lifts(), true)) {
                        continue;
                    }
                    $athlete->attempts()->create([
                        'mouvement' => $lift,
                        'numero' => 1,
                        'charge' => round($bodyweight * $ratio * $factor * 0.9 / 2.5) * 2.5,
                    ]);
                }
            }
        }

        $total = array_sum($counts);
        $this->command?->info("« {$competition->nom} » créée (n° {$competition->id}) : {$total} athlètes fictifs, 2 vagues.");
    }
}
