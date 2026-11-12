<?php

namespace App\Services;

use App\Models\Athlete;
use App\Models\Competition;
use Illuminate\Support\Collection;

class RankingService
{
    /**
     * Build the ranking for a competition. Athletes are compared only with
     * those who pushed the same bar in the same weight and age categories:
     * one group per (bar, weight category, age category). Optional filters
     * narrow which groups are included. Ties share the same rank
     * (competition ranking / "1224" style): no tie-break rule is invented.
     *
     * Athletes missing a bar or a category cannot be placed in a group and
     * are left out until the admin fixes their registration.
     */
    public function rankingForCompetition(Competition $competition, array $filters = []): Collection
    {
        return $competition->athletes()
            ->with(['weightCategory', 'ageCategory', 'bar', 'passages'])
            ->whereNotNull('bar_id')
            ->whereNotNull('weight_category_id')
            ->whereNotNull('age_category_id')
            ->when(! empty($filters['weight_category_id']), fn ($q) => $q->where('weight_category_id', $filters['weight_category_id']))
            ->when(! empty($filters['age_category_id']), fn ($q) => $q->where('age_category_id', $filters['age_category_id']))
            ->when(! empty($filters['bar_id']), fn ($q) => $q->where('bar_id', $filters['bar_id']))
            ->when(in_array($filters['sexe'] ?? null, ['M', 'F'], true), fn ($q) => $q->where('sexe', $filters['sexe']))
            ->get()
            ->groupBy(fn (Athlete $athlete) => "{$athlete->bar_id}-{$athlete->weight_category_id}-{$athlete->age_category_id}")
            ->map(function (Collection $athletes, string $key) {
                $first = $athletes->first();

                return [
                    'key' => $key,
                    'bar' => $first->bar,
                    'weight_category' => $first->weightCategory,
                    'age_category' => $first->ageCategory,
                    'athletes' => $this->rankAthletes($athletes),
                ];
            })
            ->sortBy([
                fn ($a, $b) => $a['bar']->sexe <=> $b['bar']->sexe, // Femmes (F) avant Hommes (M)
                fn ($a, $b) => (float) $a['bar']->charge <=> (float) $b['bar']->charge,
                fn ($a, $b) => $a['weight_category']->sortKey() <=> $b['weight_category']->sortKey(),
                fn ($a, $b) => $a['age_category']->ordre <=> $b['age_category']->ordre,
            ])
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

    /**
     * Ranking groups as sent to the ranking screens, the local one
     * (/classement) and the online page.
     */
    public function serialize(Collection $groups): array
    {
        return $groups->map(fn (array $group) => [
            'groupe' => [
                'key' => $group['key'],
                'bar_id' => $group['bar']->id,
                'sexe' => $group['bar']->sexe,
                'charge' => (float) $group['bar']->charge,
                // Catégorie seule : la charge est affichée à part dans un bandeau.
                'titre' => "{$group['age_category']->nom} — {$group['weight_category']->displayName()}",
                // Sans le sexe, pour un affichage déjà regroupé par sexe.
                'categorie' => "{$group['age_category']->nom} — {$group['weight_category']->nom}",
            ],
            'athletes' => collect($group['athletes'])->map(fn (array $entry) => [
                'id' => $entry['athlete']->id,
                'rank' => $entry['rank'],
                'prenom' => $entry['athlete']->prenom,
                'nom' => $entry['athlete']->nom,
                'nom_complet' => $entry['athlete']->nomComplet(),
                'club' => $entry['athlete']->club,
                'statut' => $entry['athlete']->statut,
                'repetitions' => $entry['repetitions'],
            ])->values()->all(),
        ])->values()->all();
    }
}
