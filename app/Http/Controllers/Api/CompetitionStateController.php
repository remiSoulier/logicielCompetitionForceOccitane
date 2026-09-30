<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CurrentCompetitionService;
use App\Services\LiveStateService;
use App\Services\RankingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompetitionStateController extends Controller
{
    public function __construct(
        private CurrentCompetitionService $currentCompetitionService,
        private LiveStateService $liveStateService,
        private RankingService $rankingService,
    ) {
    }

    public function live(): JsonResponse
    {
        $competition = $this->currentCompetitionService->get();

        if (! $competition) {
            return response()->json([
                'competition' => null,
                'currentAthlete' => null,
                'currentPassage' => null,
                'nextAthlete' => null,
                'previousAthlete' => null,
            ]);
        }

        return response()->json($this->liveStateService->build($competition));
    }

    public function ranking(Request $request): JsonResponse
    {
        $competition = $this->currentCompetitionService->get();

        if (! $competition) {
            return response()->json(['groups' => []]);
        }

        $groups = $this->rankingService->rankingForCompetition($competition, $request->only([
            'weight_category_id', 'age_category_id', 'charge',
        ]));

        return response()->json([
            'groups' => $groups->map(function ($group) {
                return [
                    'competition_category' => [
                        'id' => $group['competition_category']?->id,
                        'label' => $group['competition_category']?->label(),
                        // Libellé sans la charge, affichée à part dans un bandeau.
                        'titre' => $group['competition_category']?->nom
                            ?: collect([
                                $group['competition_category']?->ageCategory?->nom,
                                $group['competition_category']?->weightCategory?->displayName(),
                            ])->filter()->implode(' — '),
                        'charge' => $group['competition_category']?->charge !== null
                            ? (float) $group['competition_category']->charge
                            : null,
                    ],
                    'athletes' => collect($group['athletes'])->map(function ($entry) {
                        $athlete = $entry['athlete'];

                        return [
                            'id' => $athlete->id,
                            'rank' => $entry['rank'],
                            'prenom' => $athlete->prenom,
                            'nom' => $athlete->nom,
                            'nom_complet' => $athlete->nomComplet(),
                            'club' => $athlete->club,
                            'statut' => $athlete->statut,
                            'repetitions' => $entry['repetitions'],
                        ];
                    })->values(),
                ];
            })->values(),
        ]);
    }
}
