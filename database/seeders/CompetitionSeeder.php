<?php

namespace Database\Seeders;

use App\Models\Athlete;
use App\Models\Bar;
use App\Models\Competition;
use App\Models\User;
use App\Services\CategoryService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;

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

        $competition = Competition::create([
            'nom' => 'Challenge Développé Couché',
            'date' => now()->addMonths(2)->toDateString(),
            'lieu' => 'Toulouse',
            'statut' => 'preparation',
        ]);

        // Catégories de poids officielles (IPF), propres à chaque sexe :
        // "-63 kg" = jusqu'à 63 kg inclus, "+84 kg" = au-delà de 84 kg.
        $this->seedCategoriesAndBars($competition);
        $this->seedAthletes($competition);
        $this->seedPassageGroups($competition);
    }

    /**
     * 90 athletes of the 2026 French bench press championships (FFForce,
     * Le Crès, 26/02/2026), exported from OpenPowerlifting and reduced to
     * the columns needed here. The 16 Open champions (one per weight class
     * and sex) are all included; the others were picked evenly across the
     * weight classes, in the proportion of the original results (33 women,
     * 57 men).
     */
    private const ATHLETES_CSV = __DIR__.'/data/ffforce_2616_dc.csv';

    /**
     * OpenPowerlifting division → age category of the challenge.
     */
    private const DIVISION_CATEGORIES = [
        'Sub-Juniors' => 'Junior',
        'Juniors' => 'Junior',
        'Open' => 'Senior',
        'Masters 1' => 'Master',
        'Masters 2' => 'Master',
        'Masters 3' => 'Master',
        'Masters 4' => 'Master',
    ];

    /**
     * OpenPowerlifting division → age reached in the calendar year.
     */
    private const DIVISION_AGES = [
        'Sub-Juniors' => [14, 18],
        'Juniors' => [19, 23],
        'Open' => [24, 39],
        'Masters 1' => [40, 49],
        'Masters 2' => [50, 59],
        'Masters 3' => [60, 69],
        'Masters 4' => [70, 150],
    ];

    /**
     * Target size of a passage group.
     */
    private const GROUP_SIZE = 20;

    private function seedAthletes(Competition $competition): void
    {
        $categoryService = app(CategoryService::class);
        $competitionYear = Carbon::parse($competition->date)->year;
        $bars = $competition->bars()->orderBy('charge')->get()->groupBy('sexe');
        $ageCategories = $competition->ageCategories()->get()->keyBy('nom');

        $rows = array_map('str_getcsv', file(self::ATHLETES_CSV, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
        $header = array_shift($rows);

        foreach ($rows as $index => $row) {
            $data = array_combine($header, $row);
            [$prenom, $nom] = array_pad(explode(' ', trim($data['nom_complet']), 2), 2, '');
            $sexe = $data['sexe'];

            // Only the birth year counts for the categories (age reached in
            // the year); the source has no exact date, so 1 January is used.
            $birthDate = Carbon::create($competitionYear - $this->yearAge($data), 1, 1);
            $detected = $categoryService->tryDetectCategory((float) $data['poids'], $sexe, $birthDate, $competition);

            // The real division wins (a Master may compete in the Open): it
            // then counts as a manual choice, kept by any recalculation.
            $ageCategoryId = $ageCategories->get(self::DIVISION_CATEGORIES[$data['division']] ?? '')?->id
                ?? $detected['age_category']?->id;

            Athlete::create([
                'competition_id' => $competition->id,
                'prenom' => $prenom,
                'nom' => $nom,
                'sexe' => $sexe,
                'date_naissance' => $birthDate->toDateString(),
                'poids' => $data['poids'],
                'club' => null,
                'weight_category_id' => $detected['weight_category']?->id,
                'age_category_id' => $ageCategoryId,
                'age_category_manual' => $ageCategoryId !== $detected['age_category']?->id,
                'bar_id' => $this->chosenBar($bars->get($sexe, collect()), (float) $data['best_dc'])?->id,
                'ordre_passage' => $index + 1,
                'statut' => 'a_venir',
            ]);
        }
    }

    /**
     * Age reached in the calendar year. OpenPowerlifting writes "38.5" when
     * only the birth year is known (39 in the year); for an exact age, the
     * division tells whether the birthday had already passed.
     */
    private function yearAge(array $data): int
    {
        $age = (float) $data['age'];

        if (fmod($age, 1.0) !== 0.0) {
            return (int) ceil($age);
        }

        [$min, $max] = self::DIVISION_AGES[$data['division']] ?? [0, 150];

        return ($age >= $min && $age <= $max) ? (int) $age : (int) $age + 1;
    }

    /**
     * Bar for a repetition challenge: the heaviest bar of their sex that does
     * not exceed 70 % of their best bench press, or else the lightest one.
     */
    private function chosenBar(Collection $bars, float $bestBench): ?Bar
    {
        return $bars->filter(fn (Bar $bar) => (float) $bar->charge <= 0.7 * $bestBench)->last() ?? $bars->first();
    }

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
