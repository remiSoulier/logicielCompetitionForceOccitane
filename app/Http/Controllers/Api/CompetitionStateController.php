<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CurrentCompetitionService;
use App\Services\CurrentPlatformService;
use App\Services\GeneralRankingService;
use App\Services\IpfRankingService;
use App\Services\IpfStateService;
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
        private IpfStateService $ipfStateService,
        private IpfRankingService $ipfRankingService,
    ) {}

    /**
     * IPF screens (room, OBS banner, loaders, warm-up room): the attempt on
     * the platform, its lights and clock, the round and the flight sheet.
     */
    public function ipf(): JsonResponse
    {
        $competition = $this->currentCompetitionService->get();

        if (! $competition?->isIpf()) {
            return response()->json(['competition' => $competition ? $this->liveStateService->serializeCompetition($competition) : null, 'ipf' => false]);
        }

        return response()->json($this->ipfStateService->build($competition, app(CurrentPlatformService::class)->get($competition)) + ['ipf' => true]);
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
                'followingAthlete' => null,
                'previousAthlete' => null,
            ]);
        }

        return response()->json($this->liveStateService->build($competition, app(CurrentPlatformService::class)->get($competition)));
    }

    /**
     * Warm-up room: the next athletes waiting, « n » of them (12 by default).
     */
    public function warmUp(Request $request): JsonResponse
    {
        $competition = $this->currentCompetitionService->get();

        if (! $competition) {
            return response()->json(['competition' => null, 'currentAthlete' => null, 'attente' => []]);
        }

        $count = min(max((int) $request->query('n', 12), 1), 40);

        return response()->json($this->liveStateService->warmUp($competition, $count, app(CurrentPlatformService::class)->get($competition)));
    }

    public function ranking(Request $request): JsonResponse
    {
        $competition = $this->currentCompetitionService->get();

        if (! $competition) {
            return response()->json(['groups' => [], 'general' => []]);
        }

        // IPF: by weight × age category on the total, and best lifter (GL points).
        if ($competition->isIpf()) {
            return response()->json(['groups' => [], 'general' => [], 'ipf' => $this->ipfRankingService->serialize($competition)]);
        }

        $groups = $this->rankingService->rankingForCompetition($competition, $request->only([
            'weight_category_id', 'age_category_id', 'bar_id', 'sexe',
        ]));

        return response()->json([
            'groups' => $this->rankingService->serialize($groups),
            // Classement général (indice e1RM × GL), toutes catégories confondues.
            // Bench press only (IPF GL bench points): empty for the other movements.
            'general' => $competition->hasGeneralRanking()
                ? $this->generalRankingService->serialize($this->generalRankingService->ranking($competition))
                : [],
        ]);
    }
}
