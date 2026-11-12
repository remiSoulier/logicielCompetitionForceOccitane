<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CurrentCompetitionService;
use App\Services\GeneralRankingService;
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
        private GeneralRankingService $generalRankingService,
    ) {}

    public function live(): JsonResponse
    {
        $competition = $this->currentCompetitionService->get();

        if (! $competition) {
            return response()->json([
                'competition' => null,
                'currentAthlete' => null,
                'currentPassage' => null,
                'nextAthlete' => null,
                'followingAthlete' => null,
                'previousAthlete' => null,
            ]);
        }

        return response()->json($this->liveStateService->build($competition));
    }

    public function ranking(Request $request): JsonResponse
    {
        $competition = $this->currentCompetitionService->get();

        if (! $competition) {
            return response()->json(['groups' => [], 'general' => []]);
        }

        $groups = $this->rankingService->rankingForCompetition($competition, $request->only([
            'weight_category_id', 'age_category_id', 'bar_id', 'sexe',
        ]));

        return response()->json([
            'groups' => $this->rankingService->serialize($groups),
            // Classement général (indice e1RM × GL), toutes catégories confondues.
            'general' => $this->generalRankingService->serialize($this->generalRankingService->ranking($competition)),
        ]);
    }
}
