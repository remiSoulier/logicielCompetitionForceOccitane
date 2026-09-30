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
            'weight_category_id', 'age_category_id', 'bar_id', 'sexe',
        ]));

        return response()->json([
            'groups' => $groups->map(function ($group) {
                return [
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
