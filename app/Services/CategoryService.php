<?php

namespace App\Services;

use App\Exceptions\DomainActionException;
use App\Models\AgeCategory;
use App\Models\Athlete;
use App\Models\Competition;
use App\Models\WeightCategory;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class CategoryService
{
    /**
     * Find every weight category of the competition matching the given
     * weight, restricted to the athlete's sex (men and women have separate
     * weight category tables). A category reserved to the young (age_max)
     * only matches an athlete of that age or younger.
     */
    public function matchingWeightCategories(float $weight, string $sexe, Competition $competition, ?int $age = null): Collection
    {
        return $competition->weightCategories()
            ->where('sexe', $sexe)
            ->get()
            ->filter(function (WeightCategory $category) use ($weight, $age) {
                $min = $category->poids_min !== null ? (float) $category->poids_min : null;
                $max = $category->poids_max !== null ? (float) $category->poids_max : null;
                $allowed = $category->age_max === null || ($age !== null && $age <= $category->age_max);

                return $allowed && ($min === null || $weight >= $min) && ($max === null || $weight <= $max);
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
     * A category reserved to the young wins over an open one (a Junior of
     * 50 kg goes in -53 kg, a Senior of 50 kg in -59 kg).
     */
    public function getWeightCategory(float $weight, string $sexe, Competition $competition, ?int $age = null): WeightCategory
    {
        $matches = $this->matchingWeightCategories($weight, $sexe, $competition, $age);
        $reserved = $matches->whereNotNull('age_max');
        if ($matches->count() > 1 && $reserved->count() === 1) {
            return $reserved->first();
        }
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
     * Age used for the categories. IPF / FFForce rule (default): the age
     * reached during the calendar year of the competition, whatever the
     * birthday: someone born on 20/12/2002 is 24 for the whole of 2026, even
     * in March. WRPF rule (« age au jour »): the age on the day of the
     * competition.
     */
    public static function ageInCompetitionYear(Carbon $birthDate, Competition $competition): int
    {
        $date = Carbon::parse($competition->date);

        if ($competition->age_au_jour) {
            return (int) $birthDate->copy()->startOfDay()->diffInYears($date->startOfDay());
        }

        return $date->year - $birthDate->year;
    }

    /**
     * Resolve the single age category for a birth date (age reached in the
     * competition's calendar year).
     */
    public function getAgeCategory(Carbon $birthDate, Competition $competition): AgeCategory
    {
        $age = self::ageInCompetitionYear($birthDate, $competition);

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
     * category (or a bodyweight not weighed yet) does not prevent the age
     * category from being found. Returns
     * null for a dimension that could not be resolved, with the reason in
     * "messages". Used both for UI previews and when saving an athlete.
     */
    public function tryDetectCategory(?float $weight, string $sexe, Carbon $birthDate, Competition $competition): array
    {
        $result = ['weight_category' => null, 'age_category' => null, 'messages' => []];

        // No bodyweight yet: it is measured at the weigh-in. Not an error.
        if ($weight !== null) {
            try {
                $result['weight_category'] = $this->getWeightCategory($weight, $sexe, $competition, self::ageInCompetitionYear($birthDate, $competition));
            } catch (DomainActionException $exception) {
                $result['messages'][] = $exception->getMessage();
            }
        }

        try {
            $result['age_category'] = $this->getAgeCategory($birthDate, $competition);
        } catch (DomainActionException $exception) {
            $result['messages'][] = $exception->getMessage();
        }

        return $result;
    }

    /**
     * Categories that bodyweight and birth date give for this athlete today.
     */
    public function detectFor(Athlete $athlete): array
    {
        return $this->tryDetectCategory(
            $athlete->poids === null ? null : (float) $athlete->poids,
            $athlete->sexe,
            Carbon::parse($athlete->date_naissance),
            $athlete->competition,
        );
    }

    /**
     * Athletes whose AUTOMATIC category no longer matches their bodyweight or
     * age (typically after a change of bounds). Categories chosen by hand are
     * never reported. Each entry: athlete, and for each dimension that
     * changes, [current category, new category] (the new one may be null when
     * no category matches anymore).
     */
    public function outdatedAthletes(Competition $competition): Collection
    {
        return $competition->athletes()
            ->with(['competition', 'weightCategory', 'ageCategory'])
            ->orderBy('nom')
            ->get()
            ->map(function (Athlete $athlete) {
                $detected = $this->detectFor($athlete);
                $changes = [];

                // Not weighed yet: the weight category (declared at
                // registration) is provisional, the weigh-in will set it.
                if ($athlete->poids !== null && ! $athlete->weight_category_manual && $athlete->weight_category_id !== $detected['weight_category']?->id) {
                    $changes['weight'] = [$athlete->weightCategory, $detected['weight_category']];
                }

                if (! $athlete->age_category_manual && $athlete->age_category_id !== $detected['age_category']?->id) {
                    $changes['age'] = [$athlete->ageCategory, $detected['age_category']];
                }

                return $changes ? ['athlete' => $athlete] + $changes : null;
            })
            ->filter()
            ->values();
    }

    /**
     * Apply outdatedAthletes(): automatic categories are recomputed, manual
     * ones are left alone. Returns the number of athletes updated.
     */
    public function recalculate(Competition $competition): int
    {
        $outdated = $this->outdatedAthletes($competition);

        foreach ($outdated as $entry) {
            $entry['athlete']->update(array_filter([
                'weight_category_id' => isset($entry['weight']) ? $entry['weight'][1]?->id : false,
                'age_category_id' => isset($entry['age']) ? $entry['age'][1]?->id : false,
            ], fn ($value) => $value !== false));
        }

        return $outdated->count();
    }
}
