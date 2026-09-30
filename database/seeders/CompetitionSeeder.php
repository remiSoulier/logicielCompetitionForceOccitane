<?php

namespace Database\Seeders;

use App\Exceptions\DomainActionException;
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

        $weightDefinitions = [
            ['nom' => '-70 kg', 'poids_min' => null, 'poids_max' => 70],
            ['nom' => '-80 kg', 'poids_min' => 70.01, 'poids_max' => 80],
            ['nom' => '-90 kg', 'poids_min' => 80.01, 'poids_max' => 90],
            ['nom' => '-100 kg', 'poids_min' => 90.01, 'poids_max' => 100],
            ['nom' => '+100 kg', 'poids_min' => 100.01, 'poids_max' => null],
        ];

        // Men and women each have their own weight category table (same
        // bodyweight thresholds here; charges below can be tuned per sex).
        $weightCategoriesBySexe = [];
        foreach (['M', 'F'] as $sexe) {
            $weightCategoriesBySexe[$sexe] = collect($weightDefinitions)->map(
                fn (array $def, int $i) => $competition->weightCategories()->create($def + ['sexe' => $sexe, 'ordre' => $i])
            )->values();
        }

        $ageDefinitions = [
            ['nom' => 'Junior', 'age_min' => 18, 'age_max' => 23],
            ['nom' => 'Senior', 'age_min' => 24, 'age_max' => 39],
            ['nom' => 'Master', 'age_min' => 40, 'age_max' => null],
        ];

        $ageCategories = collect($ageDefinitions)->map(
            fn (array $def, int $i) => $competition->ageCategories()->create($def + ['ordre' => $i])
        )->values();

        // Charges (kg) indexed the same order as the weight definitions, per age category.
        $chargesByAge = [
            'Junior' => [60, 70, 80, 90, 100],
            'Senior' => [70, 80, 90, 100, 110],
            'Master' => [50, 60, 70, 80, 90],
        ];

        $ordre = 0;
        foreach (['M', 'F'] as $sexe) {
            foreach ($ageCategories as $ageCategory) {
                foreach ($weightCategoriesBySexe[$sexe] as $index => $weightCategory) {
                    $competition->competitionCategories()->create([
                        'weight_category_id' => $weightCategory->id,
                        'age_category_id' => $ageCategory->id,
                        'charge' => $chargesByAge[$ageCategory->nom][$index],
                        'ordre' => $ordre++,
                    ]);
                }
            }
        }

        $this->seedAthletes($competition);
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
                'poids' => fake()->randomFloat(2, 55, 145),
                'club' => fake()->randomElement($clubs),
                'ordre_passage' => $i,
                'statut' => 'a_venir',
            ]);
            $athlete->setRelation('competition', $competition);

            try {
                $athlete->competition_category_id = $categoryService->getCompetitionCategory($athlete)->id;
            } catch (DomainActionException) {
                $athlete->competition_category_id = null;
            }

            $athlete->save();
        }
    }
}
