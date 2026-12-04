<?php

namespace App\Services;

use App\Models\Competition;

/**
 * The result sheet of a competition, as sections of rows, shared by the PDF
 * and the CSV export:
 *
 * - max reps: one section per bar × weight category (rank, repetitions),
 *   then the general ranking by index when the competition has one;
 * - IPF: one section per weight × age category (bodyweight, the three
 *   attempts of each lift, total, GL points), then the best lifters.
 *
 * A cell is a string, or ['v' => text, 's' => style] for an attempt:
 * « ok » good lift, « ko » no lift, « nt » not taken. Before the competition
 * is closed the sheet is provisional.
 */
class ResultSheetService
{
    public const LIFT_SHORT = ['squat' => 'SQ', 'bench' => 'DC', 'deadlift' => 'SDT'];

    public function __construct(
        private RankingService $rankingService,
        private GeneralRankingService $generalRankingService,
        private IpfRankingService $ipfRankingService,
    ) {}

    /** @return array{provisoire: bool, ipf: bool, sections: list<array{titre: string, colonnes: list<string>, lignes: list<list<mixed>>}>} */
    public function build(Competition $competition): array
    {
        return [
            'provisoire' => ! $competition->isTerminee(),
            'ipf' => $competition->isIpf(),
            'sections' => $competition->isIpf() ? $this->ipf($competition) : $this->maxReps($competition),
        ];
    }

    private function maxReps(Competition $competition): array
    {
        $sections = collect($this->rankingService->serialize($this->rankingService->rankingForCompetition($competition)))
            ->map(fn (array $group) => [
                'titre' => "{$group['groupe']['titre']} · barre ".self::kg($group['groupe']['charge']),
                'colonnes' => ['Rang', 'Athlète', 'Club', 'Répétitions'],
                'lignes' => collect($group['athletes'])->map(fn (array $a) => [
                    $a['rank'] ?? (($a['hors_match'] ?? false) ? 'HM' : '—'), $a['nom_complet'], $a['club'] ?? '',
                    $a['statut'] === 'forfait' ? 'Forfait' : ($a['statut'] === 'termine' ? (string) $a['repetitions'] : '—'),
                ])->all(),
            ])->all();

        if ($competition->hasGeneralRanking()) {
            $general = $this->generalRankingService->serialize($this->generalRankingService->ranking($competition));
            foreach (collect($general)->groupBy('section_titre') as $title => $entries) {
                $sections[] = [
                    'titre' => 'Classement général'.($title ? " · {$title}" : ''),
                    'colonnes' => ['Rang', 'Athlète', 'Club', 'Catégorie', 'Barre', 'Répétitions', 'Indice'],
                    'lignes' => $entries->map(fn (array $e) => [
                        $e['rank'] ?? (($e['hors_match'] ?? false) ? 'HM' : '—'), $e['nom_complet'], $e['club'] ?? '', $e['categorie'] ?? '',
                        self::kg($e['charge']), (string) $e['repetitions'], $e['indice'] === null ? '' : self::number($e['indice'], 2),
                    ])->all(),
                ];
            }
        }

        return $sections;
    }

    private function ipf(Competition $competition): array
    {
        $data = $this->ipfRankingService->serialize($competition);
        $lifts = $data['mouvements'];
        $resultLabel = count($lifts) > 1 ? 'Total' : 'Meilleur';

        $attemptHeads = collect($lifts)->flatMap(fn (string $lift) => array_map(fn ($n) => self::LIFT_SHORT[$lift].$n, [1, 2, 3]))->all();
        $result = fn (array $a) => $a['abandon'] && $a['sans_total'] ? 'Abandon' : ($a['sans_total'] ? 'Sans total' : ($a['total'] === null ? '—' : self::kg($a['total'])));

        $sections = collect($data['categories'])->map(fn (array $group) => [
            'titre' => $group['titre'],
            'colonnes' => ['Rang', 'Athlète', 'Club', 'PDC', ...$attemptHeads, $resultLabel, 'Points GL'],
            'lignes' => collect($group['athletes'])->map(fn (array $a) => [
                $a['rank'] ?? (($a['hors_match'] ?? false) ? 'HM' : '—'), $a['nom_complet'], $a['club'] ?? '', $a['poids'] === null ? '' : self::kg($a['poids']),
                ...collect($lifts)->flatMap(fn (string $lift) => array_map(
                    fn ($i) => self::attempt($a['essais'][$lift][$i] ?? null), [0, 1, 2],
                ))->all(),
                $result($a), $a['gl'] === null ? '' : self::number($a['gl'], 2),
            ])->all(),
        ])->all();

        foreach ($data['meilleurs_listes'] as $list) {
            $best = $list['athletes'];
            $label = ($list['sexe'] === 'F' ? 'Femmes' : 'Hommes').($list['equipe'] ? ', équipé' : '');
            if ($best) {
                $sections[] = [
                    'titre' => "Meilleur athlète · {$label} (points IPF GL)",
                    'colonnes' => ['Rang', 'Athlète', 'Club', 'Catégorie', 'PDC', $resultLabel, 'Points GL'],
                    'lignes' => collect($best)->map(fn (array $a) => [
                        $a['rank'] ?? (($a['hors_match'] ?? false) ? 'HM' : '—'), $a['nom_complet'], $a['club'] ?? '', $a['categorie'] ?? '',
                        $a['poids'] === null ? '' : self::kg($a['poids']), $result($a), self::number($a['gl'], 2),
                    ])->all(),
                ];
            }
        }

        return $sections;
    }

    /** An attempt cell: the weight, with its result. */
    private static function attempt(?array $attempt): array
    {
        if (! $attempt || $attempt['charge'] === null || ! in_array($attempt['statut'], ['valide', 'refuse'], true)) {
            return ['v' => '', 's' => 'nt'];
        }

        return ['v' => self::kg($attempt['charge']), 's' => $attempt['statut'] === 'valide' ? 'ok' : 'ko'];
    }

    public static function kg(float|int|string $value): string
    {
        return self::number((float) $value, 2, true);
    }

    public static function number(float|int|string $value, int $decimals, bool $trim = false): string
    {
        $text = number_format((float) $value, $decimals, ',', ' ');

        return $trim ? rtrim(rtrim($text, '0'), ',') : $text;
    }
}
