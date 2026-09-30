<?php

namespace App\Services;

use App\Models\Athlete;
use App\Models\Competition;
use Illuminate\Support\Collection;

class RankingService
{
    /**
     * Build the ranking for a competition, grouped by full competition
     * category (weight + age + charge). Optional filters narrow which
     * categories are included. Ties share the same rank (competition ranking
     * / "1224" style): no tie-break rule is invented.
     */
    public function rankingForCompetition(Competition $competition, array $filters = []): Collection
    {
        $query = $competition->athletes()
            ->with(['competitionCategory.weightCategory', 'competitionCategory.ageCategory', 'passages'])
            ->whereNotNull('competition_category_id');

        if (! empty($filters['weight_category_id'])) {
            $query->whereHas(
                'competitionCategory',
                fn ($q) => $q->where('weight_category_id', $filters['weight_category_id'])
            );
        }

        if (! empty($filters['age_category_id'])) {
            $query->whereHas(
                'competitionCategory',
                fn ($q) => $q->where('age_category_id', $filters['age_category_id'])
            );
        }

        if (! empty($filters['charge'])) {
            $query->whereHas(
                'competitionCategory',
                fn ($q) => $q->where('charge', $filters['charge'])
            );
        }

        return $query->get()
            ->groupBy('competition_category_id')
            ->map(function (Collection $athletes) {
                $category = $athletes->first()->competitionCategory;

                return [
                    'competition_category' => $category,
                    'athletes' => $this->rankAthletes($athletes),
                ];
            })
            ->sortBy(fn ($group) => $group['competition_category']?->ordre ?? 0)
            ->values();
    }

    /**
     * Assign ranks within a single category: athletes with a result first,
     * sorted by repetitions desc, with equal repetitions sharing the same
     * rank. Athletes without a result (à venir, en cours, forfait) are listed
     * afterwards and never shift the ranks of those who finished.
     */
    private function rankAthletes(Collection $athletes): Collection
    {
        $sorted = $athletes
            ->map(fn (Athlete $athlete) => [
                'athlete' => $athlete,
                // Uses the eager-loaded passages instead of currentPassage()
                // to avoid one query per athlete.
                'repetitions' => (int) ($athlete->passages->sortByDesc('id')->first()?->repetitions ?? 0),
                'has_result' => $athlete->statut === 'termine',
            ])
            ->sortBy([
                fn ($a, $b) => $b['has_result'] <=> $a['has_result'],
                fn ($a, $b) => $b['repetitions'] <=> $a['repetitions'],
            ])
            ->values();

        $rank = 0;
        $previousRepetitions = null;
        $seen = 0;

        return $sorted->map(function ($entry) use (&$rank, &$previousRepetitions, &$seen) {
            if (! $entry['has_result']) {
                $entry['rank'] = null;

                return $entry;
            }

            $seen++;

            if ($previousRepetitions === null || $entry['repetitions'] !== $previousRepetitions) {
                $rank = $seen;
            }

            $previousRepetitions = $entry['repetitions'];
            $entry['rank'] = $rank;

            return $entry;
        });
    }
}
