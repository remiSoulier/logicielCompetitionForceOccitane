<?php

namespace App\Services;

use App\Models\Competition;
use App\Support\CategoryGrids;
use Illuminate\Support\Facades\DB;

/**
 * Imports a federation grid into a competition: its weight and age
 * categories are added (those already there under the same name are
 * kept), then the athletes' automatic categories are recomputed.
 */
class CategoryGridService
{
    public function __construct(private CategoryService $categoryService) {}

    /** @return array{poids: int, ages: int, athletes: int} what was added, athletes recategorised */
    public function import(Competition $competition, string $key): array
    {
        $grid = CategoryGrids::GRIDS[$key];

        $added = DB::transaction(function () use ($competition, $grid) {
            $weights = 0;
            foreach ($grid['poids'] as $sexe => $classes) {
                $existing = $competition->weightCategories()->where('sexe', $sexe)->pluck('nom')->all();
                $order = (int) $competition->weightCategories()->where('sexe', $sexe)->max('ordre');
                $previous = null;

                foreach ($classes as [$name, $max, $ageMax]) {
                    // A class reserved to the young does not move the lower
                    // bound of the next one (-59 kg starts at 0 for a Senior).
                    $min = $previous;
                    if ($ageMax === null) {
                        $previous = $max;
                    }
                    if (in_array($name, $existing, true)) {
                        continue;
                    }
                    $competition->weightCategories()->create([
                        'sexe' => $sexe, 'nom' => $name,
                        'poids_min' => $min === null ? null : $min + 0.01,
                        'poids_max' => $max, 'age_max' => $ageMax, 'ordre' => ++$order,
                    ]);
                    $weights++;
                }
            }

            $ages = 0;
            $existing = $competition->ageCategories()->pluck('nom')->all();
            $order = (int) $competition->ageCategories()->max('ordre');
            foreach ($grid['ages'] as [$name, $min, $max]) {
                if (in_array($name, $existing, true)) {
                    continue;
                }
                $competition->ageCategories()->create(['nom' => $name, 'age_min' => $min, 'age_max' => $max, 'ordre' => ++$order]);
                $ages++;
            }

            // How the age is counted follows the federation.
            $competition->update(['age_au_jour' => $grid['age_au_jour']]);

            return ['poids' => $weights, 'ages' => $ages];
        });

        return $added + ['athletes' => $this->categoryService->recalculate($competition)];
    }
}
