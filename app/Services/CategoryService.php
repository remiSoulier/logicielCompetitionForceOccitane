<?php

namespace App\Services;

use App\Exceptions\DomainActionException;
use App\Models\AgeCategory;
use App\Models\Competition;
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
     * Detect the weight and age categories independently: a missing weight
     * category does not prevent the age category from being found. Returns
     * null for a dimension that could not be resolved, with the reason in
     * "messages". Used both for UI previews and when saving an athlete.
     */
    public function tryDetectCategory(float $weight, string $sexe, Carbon $birthDate, Competition $competition): array
    {
        $result = ['weight_category' => null, 'age_category' => null, 'messages' => []];

        try {
            $result['weight_category'] = $this->getWeightCategory($weight, $sexe, $competition);
        } catch (DomainActionException $exception) {
            $result['messages'][] = $exception->getMessage();
        }

        try {
            $result['age_category'] = $this->getAgeCategory($birthDate, $competition);
        } catch (DomainActionException $exception) {
            $result['messages'][] = $exception->getMessage();
        }

        return $result;
    }
}
