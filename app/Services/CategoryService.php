<?php

namespace App\Services;

use App\Exceptions\DomainActionException;
use App\Models\AgeCategory;
use App\Models\Athlete;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\WeightCategory;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class CategoryService
{
    /**
     * Find every weight category of the competition matching the given
     * weight, restricted to the athlete's sex (men and women have separate
     * weight category tables).
     */
    public function matchingWeightCategories(float $weight, string $sexe, Competition $competition): Collection
    {
        return $competition->weightCategories()
            ->where('sexe', $sexe)
            ->get()
            ->filter(function (WeightCategory $category) use ($weight) {
                $min = $category->poids_min !== null ? (float) $category->poids_min : null;
                $max = $category->poids_max !== null ? (float) $category->poids_max : null;

                return ($min === null || $weight >= $min) && ($max === null || $weight <= $max);
            })
            ->values();
    }

    /**
     * Find every age category of the competition matching the given age.
     */
    public function matchingAgeCategories(int $age, Competition $competition): Collection
    {
        return $competition->ageCategories()
            ->get()
            ->filter(function (AgeCategory $category) use ($age) {
                $min = $category->age_min;
                $max = $category->age_max;

                return ($min === null || $age >= $min) && ($max === null || $age <= $max);
            })
            ->values();
    }

    /**
     * Resolve the single weight category for a weight, or throw if none/ambiguous.
     */
    public function getWeightCategory(float $weight, string $sexe, Competition $competition): WeightCategory
    {
        $matches = $this->matchingWeightCategories($weight, $sexe, $competition);
        $sexeLabel = $sexe === 'F' ? 'femmes' : 'hommes';

        if ($matches->isEmpty()) {
            throw new DomainActionException("Aucune catégorie de poids ({$sexeLabel}) ne correspond à {$weight} kg.");
        }

        if ($matches->count() > 1) {
            throw new DomainActionException('Plusieurs catégories de poids correspondent. Vérifiez la configuration.');
        }

        return $matches->first();
    }

    /**
     * Resolve the single age category for a birth date evaluated at the competition date.
     */
    public function getAgeCategory(Carbon $birthDate, Competition $competition): AgeCategory
    {
        $age = (int) $birthDate->diffInYears(Carbon::parse($competition->date));

        $matches = $this->matchingAgeCategories($age, $competition);

        if ($matches->isEmpty()) {
            throw new DomainActionException("Aucune catégorie d'âge ne correspond à {$age} ans.");
        }

        if ($matches->count() > 1) {
            throw new DomainActionException("Plusieurs catégories d'âge correspondent. Vérifiez la configuration.");
        }

        return $matches->first();
    }

    /**
     * Resolve the full competition category (weight + age) for an athlete's data.
     */
    public function getCompetitionCategory(Athlete $athlete): CompetitionCategory
    {
        $competition = $athlete->competition;

        $weightCategory = $this->getWeightCategory((float) $athlete->poids, $athlete->sexe, $competition);
        $ageCategory = $this->getAgeCategory(Carbon::parse($athlete->date_naissance), $competition);

        $category = CompetitionCategory::query()
            ->where('competition_id', $competition->id)
            ->where('weight_category_id', $weightCategory->id)
            ->where('age_category_id', $ageCategory->id)
            ->first();

        if (! $category) {
            throw new DomainActionException(
                "Aucune catégorie ne correspond à cet athlète ({$ageCategory->nom} — {$weightCategory->displayName()})."
            );
        }

        return $category;
    }

    /**
     * Attempt to resolve a category, returning null instead of throwing when
     * detection fails (used for UI previews before an athlete is saved).
     */
    public function tryDetectCategory(float $weight, string $sexe, Carbon $birthDate, Competition $competition): array
    {
        try {
            $weightCategory = $this->getWeightCategory($weight, $sexe, $competition);
            $ageCategory = $this->getAgeCategory($birthDate, $competition);
        } catch (DomainActionException $exception) {
            return [
                'success' => false,
                'message' => $exception->getMessage(),
                'competition_category' => null,
                'weight_category' => null,
                'age_category' => null,
            ];
        }

        $category = CompetitionCategory::query()
            ->where('competition_id', $competition->id)
            ->where('weight_category_id', $weightCategory->id)
            ->where('age_category_id', $ageCategory->id)
            ->first();

        if (! $category) {
            return [
                'success' => false,
                'message' => "Aucune catégorie ne correspond à cet athlète ({$ageCategory->nom} — {$weightCategory->displayName()}).",
                'competition_category' => null,
                'weight_category' => $weightCategory,
                'age_category' => $ageCategory,
            ];
        }

        return [
            'success' => true,
            'message' => null,
            'competition_category' => $category,
            'weight_category' => $weightCategory,
            'age_category' => $ageCategory,
        ];
    }
}
