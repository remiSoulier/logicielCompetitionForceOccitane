<?php

namespace App\Services;

use App\Models\Athlete;
use App\Models\Attempt;
use App\Models\Competition;
use Illuminate\Support\Collection;

/**
 * Rankings of an IPF competition (powerlifting or bench only):
 *
 * - by category (weight × age): the total (or the best bench press), ties
 *   broken by the lighter bodyweight, then by who achieved it first;
 *   athletes without a total (a lift with no good attempt) listed apart;
 * - best lifter, women and men: IPF GL points of the total (classic).
 *
 * In progress, totals and ranks are provisional (best lifts so far).
 *
 * An athlete who withdraws (« forfait ») after at least one decided attempt
 * stays ranked with what they achieved: their remaining attempts are not
 * taken, and without a good lift in every movement they have no total.
 */
class IpfRankingService
{
    /**
     * IPF GL coefficients, classic powerlifting total: [A, B, C] (« The IPF
     * GL coefficients for relative scoring », May 2020, checked against the
     * official table). The bench press ones are GeneralRankingService::GL_BENCH_CLASSIC.
     */
    public const GL_TOTAL_CLASSIC = [
        'M' => [1199.72839, 1025.18162, 0.00921],
        'F' => [610.32796, 1045.59282, 0.03048],
    ];

    public static function glPoints(float $result, float $bodyweight, string $sexe, bool $benchOnly): float
    {
        [$a, $b, $c] = ($benchOnly ? GeneralRankingService::GL_BENCH_CLASSIC : self::GL_TOTAL_CLASSIC)[$sexe === 'F' ? 'F' : 'M'];

        return 100 * $result / ($a - $b * exp(-$c * $bodyweight));
    }

    /**
     * Every athlete with their attempts, bests, total and GL points; forfaits
     * only when they withdrew after a decided attempt (« abandon »).
     */
    public function entries(Competition $competition): Collection
    {
        $lifts = $competition->lifts();
        $benchOnly = $lifts === ['bench'];

        return $competition->athletes()
            ->where(fn ($q) => $q->where('statut', '!=', 'forfait')
                ->orWhereHas('attempts', fn ($a) => $a->whereIn('statut', ['valide', 'refuse'])))
            ->with(['weightCategory', 'ageCategory', 'attempts'])
            ->get()
            ->map(function (Athlete $athlete) use ($lifts, $benchOnly) {
                $withdrawn = $athlete->statut === 'forfait';
                $best = [];
                $achieved = null;
                $bombOut = false;

                foreach ($lifts as $lift) {
                    $attempts = $athlete->attempts->where('mouvement', $lift);
                    $good = $attempts->where('statut', 'valide')->sortByDesc(fn (Attempt $a) => (float) $a->charge)->first();
                    $best[$lift] = $good ? (float) $good->charge : null;
                    $achieved = $good?->decide_le && (! $achieved || $good->decide_le->gt($achieved)) ? $good->decide_le : $achieved;

                    $over = $withdrawn || ($attempts->isNotEmpty() && $attempts->whereIn('statut', ['a_venir', 'en_cours'])->isEmpty());
                    $bombOut = $bombOut || ($over && ! $good);
                }

                $complete = ! in_array(null, $best, true);
                $total = $complete ? array_sum($best) : null;
                $bodyweight = $athlete->poids !== null ? (float) $athlete->poids : null;

                return [
                    'athlete' => $athlete,
                    'best' => $best,
                    'attempts' => collect($lifts)->mapWithKeys(fn (string $lift) => [
                        $lift => $athlete->attempts->where('mouvement', $lift)->sortBy('numero')
                            // Withdrawn: the attempts left are not taken.
                            ->map(fn (Attempt $a) => $withdrawn && ! in_array($a->statut, ['valide', 'refuse'], true)
                                ? ['charge' => null, 'statut' => 'non_tente']
                                : ['charge' => $a->charge !== null ? (float) $a->charge : null, 'statut' => $a->statut])
                            ->values()->all(),
                    ])->all(),
                    'total' => $total,
                    'sans_total' => $bombOut,
                    'abandon' => $withdrawn,
                    'termine' => $withdrawn || $athlete->attempts->whereIn('statut', ['a_venir', 'en_cours'])->isEmpty() && $athlete->attempts->isNotEmpty(),
                    'gl' => $total !== null && $bodyweight ? round(self::glPoints($total, $bodyweight, $athlete->sexe, $benchOnly), 2) : null,
                    'bodyweight' => $bodyweight,
                    'achieved_at' => $achieved,
                ];
            });
    }

    /**
     * One group per weight × age category (lightest first, women first),
     * athletes ranked inside; athletes without a full category last.
     */
    public function byCategory(Competition $competition, ?Collection $entries = null): Collection
    {
        return ($entries ?? $this->entries($competition))
            ->groupBy(fn (array $e) => $e['athlete']->weight_category_id && $e['athlete']->age_category_id
                ? "{$e['athlete']->weight_category_id}-{$e['athlete']->age_category_id}" : 'aucune')
            ->map(function (Collection $entries, string $key) {
                $athlete = $entries->first()['athlete'];

                return [
                    'key' => $key,
                    'titre' => $key === 'aucune' ? 'Sans catégorie' : $athlete->categoryLabel(),
                    'sexe' => $athlete->weightCategory?->sexe ?? $athlete->sexe,
                    'sort' => $key === 'aucune' ? [9] : [...$athlete->weightCategory->sortKey(), $athlete->ageCategory->ordre],
                    'entries' => $this->rank($entries, fn (array $e) => $e['total']),
                ];
            })
            ->sortBy(fn (array $group) => $group['sort'])
            ->values();
    }

    /** Best lifter by sex: GL points of the total, highest first. */
    public function bestLifters(Competition $competition, ?Collection $entries = null): array
    {
        $entries ??= $this->entries($competition);

        return collect(['F', 'M'])->mapWithKeys(fn (string $sexe) => [
            $sexe => $this->rank($entries->where('athlete.sexe', $sexe)->filter(fn (array $e) => $e['gl'] !== null), fn (array $e) => $e['gl'])->values(),
        ])->all();
    }

    /**
     * Highest result first; ties: lighter bodyweight, then achieved first.
     * Entries without a result come after, unranked (in progress, then
     * without a total).
     */
    private function rank(Collection $entries, callable $result): Collection
    {
        $sorted = $entries->sortBy([
            fn (array $a, array $b) => ($result($a) === null) <=> ($result($b) === null),
            fn (array $a, array $b) => $a['sans_total'] <=> $b['sans_total'],
            fn (array $a, array $b) => $result($b) <=> $result($a),
            fn (array $a, array $b) => ($a['bodyweight'] ?? INF) <=> ($b['bodyweight'] ?? INF),
            fn (array $a, array $b) => ($a['achieved_at']?->getTimestamp() ?? PHP_INT_MAX) <=> ($b['achieved_at']?->getTimestamp() ?? PHP_INT_MAX),
            fn (array $a, array $b) => $a['athlete']->nom <=> $b['athlete']->nom,
        ])->values();

        $rank = 0;

        return $sorted->map(function (array $e) use ($result, &$rank) {
            return $e + ['rank' => $result($e) === null ? null : ++$rank];
        });
    }

    /**
     * As sent to the ranking pages (local and online): what an IPF result
     * sheet shows, bodyweight included (it breaks ties).
     */
    public function serialize(Competition $competition): array
    {
        $entries = $this->entries($competition);
        $row = fn (array $e) => [
            'id' => $e['athlete']->id,
            'rank' => $e['rank'],
            'prenom' => $e['athlete']->prenom,
            'nom' => $e['athlete']->nom,
            'nom_complet' => $e['athlete']->nomComplet(),
            'club' => $e['athlete']->club,
            'sexe' => $e['athlete']->sexe,
            'categorie' => $e['athlete']->categoryLabel(),
            'poids' => $e['bodyweight'],
            'essais' => $e['attempts'],
            'meilleurs' => $e['best'],
            'total' => $e['total'],
            'sans_total' => $e['sans_total'],
            'abandon' => $e['abandon'],
            'termine' => $e['termine'],
            'gl' => $e['gl'],
        ];

        return [
            'format' => $competition->format,
            'mouvements' => $competition->lifts(),
            'categories' => $this->byCategory($competition, $entries)->map(fn (array $group) => [
                'key' => $group['key'],
                'titre' => $group['titre'],
                'sexe' => $group['sexe'],
                'athletes' => $group['entries']->map($row)->values()->all(),
            ])->all(),
            'meilleurs_athletes' => collect($this->bestLifters($competition, $entries))
                ->map(fn (Collection $list) => $list->map($row)->values()->all())
                ->all(),
        ];
    }
}
