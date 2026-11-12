<?php

namespace Database\Seeders;

use App\Models\Competition;
use App\Services\CategoryService;
use Faker\Factory as Faker;

/**
 * A competition to try things out, with fictitious athletes (no real
 * person). Can be run on the real database: it only adds a competition.
 *
 *   php artisan db:seed --class=TestCompetitionSeeder
 *
 * 30 athletes (12 women, 18 men) in passage groups; most are weighed
 * with their rack and safety heights, a few are not (to try the weigh-in).
 */
class TestCompetitionSeeder extends CompetitionSeeder
{
    private const CLUBS = ['Force Occitane', 'Montpellier Force', 'Nîmes Powerlifting', 'Béziers Barbell', 'Sète Haltéro', 'Club fictif de Lunel'];

    public function run(): void
    {
        $faker = Faker::create('fr_FR');
        $faker->seed(2026);

        $date = now()->addMonth()->startOfDay();
        $number = Competition::where('nom', 'like', 'Compétition de test%')->count() + 1;

        $competition = Competition::create([
            'nom' => 'Compétition de test'.($number > 1 ? " {$number}" : ''),
            'date' => $date->toDateString(),
            'lieu' => 'Salle de test',
            'statut' => 'preparation',
        ]);

        $this->seedCategoriesAndBars($competition);

        $categoryService = app(CategoryService::class);
        $bars = $competition->bars()->get();
        $order = 0;

        foreach (['F' => 12, 'M' => 18] as $sexe => $count) {
            for ($i = 0; $i < $count; $i++) {
                $weight = $sexe === 'F' ? $faker->randomFloat(1, 46, 92) : $faker->randomFloat(1, 58, 135);
                $age = $faker->randomElement([17, 19, 21, 23, 25, 28, 31, 34, 37, 42, 47, 55]);
                $birthDate = $date->copy()->subYears($age)->setMonth($faker->numberBetween(1, 12))->setDay($faker->numberBetween(1, 28));

                // Light bars for most, a few heavy ones: like a real start list.
                $charge = $faker->randomElement($sexe === 'F'
                    ? [40, 40, 40, 40, 40, 50, 50, 50, 50, 100]
                    : [80, 80, 80, 100, 100, 100, 100, 100, 150, 150, 200]);
                $bar = $bars->first(fn ($bar) => $bar->sexe === $sexe && (float) $bar->charge === (float) $charge);

                // A few athletes not weighed yet, two without bench settings.
                $weighed = $i % 7 !== 3;
                $detected = $categoryService->tryDetectCategory($weight, $sexe, $birthDate, $competition);

                $competition->athletes()->create([
                    'prenom' => $sexe === 'F' ? $faker->firstNameFemale() : $faker->firstNameMale(),
                    'nom' => $faker->lastName(),
                    'sexe' => $sexe,
                    'date_naissance' => $birthDate->toDateString(),
                    'club' => $faker->randomElement(self::CLUBS),
                    'bar_id' => $bar->id,
                    'poids' => $weighed ? $weight : null,
                    // Not weighed: the category declared at registration, provisional.
                    'weight_category_id' => $detected['weight_category']?->id,
                    'age_category_id' => $detected['age_category']?->id,
                    'hauteur_rack' => $weighed && $i % 5 !== 4 ? (string) $faker->numberBetween(8, 15) : null,
                    'hauteur_securites' => $weighed && $i % 5 !== 4 ? (string) $faker->numberBetween(2, 6) : null,
                    'ordre_passage' => ++$order,
                    'statut' => 'a_venir',
                ]);
            }
        }

        $this->seedPassageGroups($competition);

        $this->command?->info("« {$competition->nom} » créée (n° {$competition->id}) : 30 athlètes fictifs.");
    }
}
