<?php

namespace Database\Seeders;

use App\Models\Athlete;
use App\Models\Competition;
use App\Models\User;
use App\Services\CategoryService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class CompetitionSeeder extends Seeder
{
    public function run(): void
    {
        User::firstOrCreate(
            ['email' => 'admin@force-occitane.test'],
            [
                'name' => 'Administrateur',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
            ]
        );

        $competition = Competition::create([
            'nom' => 'Challenge Développé Couché',
            'date' => now()->addMonths(2)->toDateString(),
            'lieu' => 'Toulouse',
            'statut' => 'preparation',
        ]);

        // Catégories de poids officielles (IPF), propres à chaque sexe :
        // "-63 kg" = jusqu'à 63 kg inclus, "+84 kg" = au-delà de 84 kg.
        $weightLimits = [
            'F' => [47, 52, 57, 63, 69, 76, 84],
            'M' => [59, 66, 74, 83, 93, 105, 120],
        ];

        foreach ($weightLimits as $sexe => $limits) {
            $previous = null;

            foreach ($limits as $i => $limit) {
                $competition->weightCategories()->create([
                    'sexe' => $sexe,
                    'nom' => "-{$limit} kg",
                    'poids_min' => $previous !== null ? $previous + 0.01 : null,
                    'poids_max' => $limit,
                    'ordre' => $i,
                ]);
                $previous = $limit;
            }

            $competition->weightCategories()->create([
                'sexe' => $sexe,
                'nom' => "+{$previous} kg",
                'poids_min' => $previous + 0.01,
                'poids_max' => null,
                'ordre' => count($limits),
            ]);
        }

        $ageDefinitions = [
            ['nom' => 'Junior', 'age_min' => 18, 'age_max' => 23],
            ['nom' => 'Senior', 'age_min' => 24, 'age_max' => 39],
            ['nom' => 'Master', 'age_min' => 40, 'age_max' => null],
        ];

        $ageCategories = collect($ageDefinitions)->map(
            fn (array $def, int $i) => $competition->ageCategories()->create($def + ['ordre' => $i])
        )->values();

        // Bars offered per sex: each athlete picks one at registration,
        // independently of their weight and age categories.
        $charges = ['F' => [40, 50], 'M' => [80, 100, 150, 200]];

        foreach ($charges as $sexe => $values) {
            foreach ($values as $i => $charge) {
                $competition->bars()->create(['sexe' => $sexe, 'charge' => $charge, 'ordre' => $i]);
            }
        }

        $this->seedAthletes($competition);
        $this->seedPassageGroups($competition);
    }

    /**
     * One passage group per sex, holding every ranking category (bar ×
     * weight × age) of its athletes.
     */
    private function seedPassageGroups(Competition $competition): void
    {
        foreach (['F' => 'Groupe 1 — Femmes', 'M' => 'Groupe 2 — Hommes'] as $sexe => $nom) {
            $group = $competition->passageGroups()->create(['nom' => $nom, 'ordre' => $sexe === 'F' ? 1 : 2]);

            $competition->athletes()
                ->where('sexe', $sexe)
                ->whereNotNull('bar_id')->whereNotNull('weight_category_id')->whereNotNull('age_category_id')
                ->get(['bar_id', 'weight_category_id', 'age_category_id'])
                ->unique(fn ($athlete) => $athlete->categoryKey())
                ->each(fn ($athlete) => $group->categories()->create([
                    'bar_id' => $athlete->bar_id,
                    'weight_category_id' => $athlete->weight_category_id,
                    'age_category_id' => $athlete->age_category_id,
                ]));
        }
    }

    private function seedAthletes(Competition $competition): void
    {
        $categoryService = app(CategoryService::class);

        $clubs = [
            'Toulouse Force Club',
            'Occitanie Strength',
            'Barre Pyrénées',
            'Force du Sud',
            'Iron Occitanie',
        ];

        for ($i = 1; $i <= 20; $i++) {
            $sexe = fake()->randomElement(['M', 'F']);

            $birthDate = Carbon::parse($competition->date)
                ->subYears(fake()->numberBetween(18, 55))
                ->subDays(fake()->numberBetween(0, 364));

            $athlete = new Athlete([
                'competition_id' => $competition->id,
                'nom' => fake()->lastName(),
                'prenom' => $sexe === 'F' ? fake()->firstNameFemale() : fake()->firstNameMale(),
                'sexe' => $sexe,
                'date_naissance' => $birthDate->toDateString(),
                'poids' => $sexe === 'F' ? fake()->randomFloat(2, 45, 95) : fake()->randomFloat(2, 55, 135),
                'club' => fake()->randomElement($clubs),
                'ordre_passage' => $i,
                'statut' => 'a_venir',
            ]);

            $detected = $categoryService->tryDetectCategory(
                (float) $athlete->poids,
                $sexe,
                $birthDate,
                $competition
            );
            $athlete->weight_category_id = $detected['weight_category']?->id;
            $athlete->age_category_id = $detected['age_category']?->id;
            $athlete->bar_id = $competition->bars()->where('sexe', $sexe)->inRandomOrder()->value('id');

            $athlete->save();
        }
    }
}
