<?php

namespace App\Services;

use App\Models\Athlete;
use App\Models\Competition;
use Illuminate\Support\Collection;

/**
 * General ranking, all bars and categories together: the athletes of the
 * « classement à part » groups (Prime Time) are ranked together, the others
 * by sex. Each result is turned into an index comparable between athletes:
 *
 * 1. Estimated 1RM (Wathan formula) from the bar and the repetitions:
 *      e1RM = 100 × charge / (48.8 + 53.8 × e^(−0.075 × reps))
 * 2. IPF GL points of a classic bench press of that 1RM, with the bodyweight
 *    measured at the weigh-in (PDC):
 *      index = 100 × e1RM / (A − B × e^(−C × PDC))
 *
 * 0 repetitions gives an index of 0. An athlete not weighed cannot have an
 * index: listed without a rank until the weigh-in is recorded.
 */
class GeneralRankingService
{
    public function __construct(private PassageOrderService $passageOrderService) {}

    /**
     * IPF GL coefficients, classic (raw) bench press: [A, B, C].
     * Source: IPF GL formula (in force since 2020), checked against the
     * reference case « woman 70.5 kg, 122.5 kg → 96.78 points ».
     */
    public const GL_BENCH_CLASSIC = [
        'M' => [320.98041, 281.40258, 0.01008],
        'F' => [142.40398, 442.52671, 0.04724],
    ];

    /** Estimated 1RM in kg (Wathan). */
    public static function estimatedOneRepMax(float $charge, int $repetitions): float
    {
        if ($repetitions <= 0) {
            return 0.0;
        }

        return 100 * $charge / (48.8 + 53.8 * exp(-0.075 * $repetitions));
    }

    /** IPF GL points of a classic bench press of $lifted kg. */
    public static function glPoints(float $lifted, float $bodyweight, string $sexe): float
    {
        [$a, $b, $c] = self::GL_BENCH_CLASSIC[$sexe === 'F' ? 'F' : 'M'];

        return 100 * $lifted / ($a - $b * exp(-$c * $bodyweight));
    }

    /** The general index of a result; null without bodyweight. */
    public static function index(float $charge, int $repetitions, ?float $bodyweight, string $sexe): ?float
    {
        if ($bodyweight === null || $bodyweight <= 0) {
            return null;
        }

        if ($repetitions <= 0) {
            return 0.0;
        }

        return self::glPoints(self::estimatedOneRepMax($charge, $repetitions), $bodyweight, $sexe);
    }

    /**
     * Athletes who finished their passage, best index first, in sections:
     * one per group with its own ranking (« Prime Time », all categories and
     * sexes mixed), then the women and the men of the other groups. Each
     * entry: athlete, repetitions, e1rm, index (rounded to 2 decimals, as
     * published), section, section_titre and rank within the section; and
     * the passage group (groupe, groupe_ordre) with rank_groupe, the rank
     * within that group, all sexes mixed. Equal indexes share the same rank;
     * athletes not weighed come last, unranked.
     */
    public function ranking(Competition $competition): Collection
    {
        // Effective group of each athlete (category or individual assignment).
        $separateGroup = [];
        $sectionOrder = [];
        $passageGroup = [];
        foreach ($this->passageOrderService->plan($competition)->values() as $position => $entry) {
            foreach ($entry['athletes'] as $athlete) {
                $passageGroup[$athlete->id] = ['nom' => $entry['group']?->nom, 'ordre' => $position];
            }

            if ($entry['group']?->classement_separe) {
                $sectionOrder['groupe-'.$entry['group']->id] = count($sectionOrder);
                foreach ($entry['athletes'] as $athlete) {
                    $separateGroup[$athlete->id] = $entry['group'];
                }
            }
        }
        $sectionOrder += ['F' => count($sectionOrder), 'M' => count($sectionOrder) + 1];

        $entries = $competition->athletes()
            ->with(['bar', 'weightCategory', 'ageCategory', 'passages'])
            ->where('statut', 'termine')
            ->whereNotNull('bar_id')
            ->get()
            ->map(function (Athlete $athlete) use ($separateGroup, $passageGroup) {
                $repetitions = (int) ($athlete->passages->sortByDesc('id')->first()?->repetitions ?? 0);
                $charge = (float) $athlete->bar->charge;
                $index = self::index($charge, $repetitions, $athlete->poids === null ? null : (float) $athlete->poids, $athlete->sexe);

                $group = $separateGroup[$athlete->id] ?? null;

                return [
                    'athlete' => $athlete,
                    'repetitions' => $repetitions,
                    'e1rm' => round(self::estimatedOneRepMax($charge, $repetitions), 1),
                    'index' => $index === null ? null : round($index, 2),
                    'section' => $group ? 'groupe-'.$group->id : $athlete->sexe,
                    'section_titre' => $group ? $group->nom : ($athlete->sexe === 'F' ? 'Femmes' : 'Hommes'),
                    // Passage group, for the ranking by group (null: without group).
                    'groupe' => $passageGroup[$athlete->id]['nom'] ?? null,
                    'groupe_ordre' => $passageGroup[$athlete->id]['ordre'] ?? PHP_INT_MAX,
                ];
            })
            ->sortBy([
                fn ($a, $b) => $sectionOrder[$a['section']] <=> $sectionOrder[$b['section']],
                fn ($a, $b) => ($a['index'] === null) <=> ($b['index'] === null),
                fn ($a, $b) => $a['athlete']->isOutOfCompetition() <=> $b['athlete']->isOutOfCompetition(),
                fn ($a, $b) => $b['index'] <=> $a['index'],
                fn ($a, $b) => $a['athlete']->nom <=> $b['athlete']->nom,
            ])
            ->values();

        $entries = $this->withRanks($entries, 'rank', fn (array $entry) => $entry['section']);

        // Rank within the passage group, all sexes mixed: counted on the
        // entries in index order, then reported on each entry.
        $groupRanks = $this->withRanks(
            $entries->sortBy([
                fn ($a, $b) => ($a['index'] === null) <=> ($b['index'] === null),
                fn ($a, $b) => $b['index'] <=> $a['index'],
            ])->values(),
            'rank_groupe',
            fn (array $entry) => $entry['groupe_ordre'],
        )->mapWithKeys(fn (array $entry) => [$entry['athlete']->id => $entry['rank_groupe']]);

        return $entries->map(fn (array $entry) => $entry + ['rank_groupe' => $groupRanks[$entry['athlete']->id]]);
    }

    /**
     * Competition ranking (« 1224 »): equal indexes share a rank, the next
     * one skips. Ranks are counted separately for each $scope value.
     */
    private function withRanks(Collection $entries, string $field, callable $scope): Collection
    {
        $seen = [];
        $last = [];

        return $entries->map(function (array $entry) use ($field, $scope, &$seen, &$last) {
            // No index yet, or « hors match »: listed without a rank.
            if ($entry['index'] === null || $entry['athlete']->isOutOfCompetition()) {
                return $entry + [$field => null];
            }

            $key = $scope($entry);
            $seen[$key] = ($seen[$key] ?? 0) + 1;

            if (! isset($last[$key]) || $last[$key]['index'] !== $entry['index']) {
                $last[$key] = ['index' => $entry['index'], 'rank' => $seen[$key]];
            }

            return $entry + [$field => $last[$key]['rank']];
        });
    }

    /**
     * The passage groups in passage order, each with all its athletes (those
     * still to lift included), for the online « Par groupe » tab: it shows
     * the ranked results of a group, then who is still to come. « ordre »
     * matches the « groupe_ordre » of the ranking entries. Empty groups and
     * forfaits are left out.
     */
    public function passageGroups(Competition $competition): array
    {
        return $this->passageOrderService->plan($competition)->values()
            ->map(fn (array $entry, int $position) => [
                'nom' => $entry['group']?->nom,
                'ordre' => $position,
                'athletes' => $entry['athletes']->map(fn (Athlete $athlete) => [
                    'id' => $athlete->id,
                    'prenom' => $athlete->prenom,
                    'nom' => $athlete->nom,
                    'nom_complet' => $athlete->nomComplet(),
                    'club' => $athlete->club,
                    'sexe' => $athlete->sexe,
                    'categorie' => trim(($athlete->ageCategory?->nom ?? '').' '.($athlete->weightCategory?->nom ?? '')) ?: null,
                    'charge' => $athlete->bar ? (float) $athlete->bar->charge : null,
                    'statut' => $athlete->statut,
                ])->values()->all(),
            ])
            ->filter(fn (array $group) => $group['athletes'] !== [])
            ->values()->all();
    }

    /**
     * As sent to the ranking screens (local and online). No bodyweight nor
     * birth date: only what a published result sheet contains.
     */
    public function serialize(Collection $ranking): array
    {
        return $ranking->map(fn (array $entry) => [
            'id' => $entry['athlete']->id,
            'section' => $entry['section'],
            'section_titre' => $entry['section_titre'],
            'rank' => $entry['rank'],
            'hors_match' => $entry['athlete']->isOutOfCompetition(),
            'groupe' => $entry['groupe'],
            'groupe_ordre' => $entry['groupe_ordre'] === PHP_INT_MAX ? null : $entry['groupe_ordre'],
            'rank_groupe' => $entry['rank_groupe'],
            'prenom' => $entry['athlete']->prenom,
            'nom' => $entry['athlete']->nom,
            'nom_complet' => $entry['athlete']->nomComplet(),
            'club' => $entry['athlete']->club,
            'sexe' => $entry['athlete']->sexe,
            'categorie' => trim(($entry['athlete']->ageCategory?->nom ?? '').' '.($entry['athlete']->weightCategory?->nom ?? '')) ?: null,
            'charge' => (float) $entry['athlete']->bar->charge,
            'repetitions' => $entry['repetitions'],
            'e1rm' => $entry['e1rm'],
            'indice' => $entry['index'],
        ])->values()->all();
    }
}
