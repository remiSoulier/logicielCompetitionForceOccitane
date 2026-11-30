<?php

namespace Database\Seeders;

use App\Models\Athlete;
use App\Models\Competition;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;

/**
 * Local demo: the two demo accounts and a fictitious competition. Also the
 * base of the test seeders (categories, bars, passage groups).
 *
 *   php artisan db:seed
 */
class CompetitionSeeder extends Seeder
{
    public function run(): void
    {
        // Comptes de DÉMONSTRATION (développement local uniquement) : pour un
        // vrai compte, utiliser `php artisan fo:compte` et un mot de passe fort.
        User::firstOrCreate(
            ['email' => 'admin@force-occitane.test'],
            [
                'name' => 'Administrateur',
                'role' => User::ROLE_ADMIN,
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
            ]
        );
        User::firstOrCreate(
            ['email' => 'regie@force-occitane.test'],
            [
                'name' => 'Régie',
                'role' => User::ROLE_REGIE,
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
            ]
        );

        // Une compétition entièrement fictive (aucune personne réelle).
        $this->call(TestCompetitionSeeder::class);
    }

    /**
     * Target size of a passage group.
     */
    protected const GROUP_SIZE = 20;

    /**
     * Groups of about twenty athletes, women first: ranking categories
     * (bar × weight × age) are added in passage order and never split.
     */

    /**
     * Official grid of the challenge: IPF weight classes, Junior / Senior /
     * Master, bars offered to each sex.
     */
    protected function seedCategoriesAndBars(Competition $competition): void
    {
        $this->seedCategories($competition);

        // Bars offered per sex: each athlete picks one at registration,
        // independently of their weight and age categories.
        $charges = ['F' => [40, 50, 100], 'M' => [80, 100, 150, 200]];

        foreach ($charges as $sexe => $values) {
            foreach ($values as $i => $charge) {
                $competition->bars()->create(['sexe' => $sexe, 'charge' => $charge, 'ordre' => $i]);
            }
        }
    }

    /** IPF weight classes and Junior / Senior / Master. */
    protected function seedCategories(Competition $competition): void
    {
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

        // Catégories d'âge du challenge (âge atteint dans l'année civile) :
        // les subjuniors courent en Junior, les Masters 1 à 4 en Master.
        $ageDefinitions = [
            ['nom' => 'Junior', 'age_min' => 14, 'age_max' => 23],
            ['nom' => 'Senior', 'age_min' => 24, 'age_max' => 39],
            ['nom' => 'Master', 'age_min' => 40, 'age_max' => null],
        ];

        foreach ($ageDefinitions as $i => $definition) {
            $competition->ageCategories()->create($definition + ['ordre' => $i]);
        }
    }

    protected function seedPassageGroups(Competition $competition): void
    {
        $number = 0;

        foreach (['F' => 'Femmes', 'M' => 'Hommes'] as $sexe => $label) {
            $categories = $competition->athletes()
                ->with(['bar', 'weightCategory', 'ageCategory'])
                ->where('sexe', $sexe)
                ->whereNotNull('bar_id')->whereNotNull('weight_category_id')->whereNotNull('age_category_id')
                ->get()
                ->groupBy(fn (Athlete $athlete) => $athlete->categoryKey())
                ->sortBy(fn (Collection $athletes) => [
                    (float) $athletes->first()->bar->charge,
                    ...$athletes->first()->weightCategory->sortKey(),
                    $athletes->first()->ageCategory->ordre,
                ]);

            $total = $categories->sum(fn (Collection $athletes) => $athletes->count());
            $target = (int) ceil($total / max(1, (int) round($total / self::GROUP_SIZE)));
            $group = null;
            $size = 0;

            foreach ($categories as $athletes) {
                if (! $group || $size >= $target) {
                    $number++;
                    $group = $competition->passageGroups()->create(['nom' => "Groupe {$number} — {$label}", 'ordre' => $number]);
                    $size = 0;
                }

                $first = $athletes->first();
                $group->categories()->create([
                    'bar_id' => $first->bar_id,
                    'weight_category_id' => $first->weight_category_id,
                    'age_category_id' => $first->age_category_id,
                ]);
                $size += $athletes->count();
            }
        }
    }
}
