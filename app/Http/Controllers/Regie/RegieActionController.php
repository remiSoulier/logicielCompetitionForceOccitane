<?php

namespace App\Http\Controllers\Regie;

use App\Exceptions\DomainActionException;
use App\Http\Controllers\Controller;
use App\Models\Athlete;
use App\Models\Passage;
use App\Services\CompetitionService;
use App\Services\CurrentCompetitionService;
use App\Services\CurrentPlatformService;
use App\Services\PassageOrderService;
use App\Services\PassageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RegieActionController extends Controller
{
    public function __construct(
        private PassageService $passageService,
        private CompetitionService $competitionService,
        private CurrentCompetitionService $currentCompetitionService,
    ) {}

    public function startPassage(Request $request): JsonResponse
    {
        $request->validate(['athlete_id' => ['required', 'integer', 'exists:athletes,id']]);

        $athlete = Athlete::findOrFail($request->input('athlete_id'));
        $this->ensureCurrent($athlete->competition_id);
        // This régie's platform only.
        $competition = $this->currentCompetitionService->get();
        abort_unless(app(PassageOrderService::class)->platformFor($athlete)->id === app(CurrentPlatformService::class)->get($competition)->id,
            403, "Cet athlète n'est pas sur ce plateau.");

        try {
            $passage = $this->passageService->start($athlete);
        } catch (DomainActionException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['passage' => $passage->fresh()]);
    }

    public function finishPassage(Request $request): JsonResponse
    {
        $request->validate(['passage_id' => ['required', 'integer', 'exists:passages,id']]);

        $passage = Passage::findOrFail($request->input('passage_id'));
        $this->ensureCurrent($passage->athlete->competition_id);

        try {
            $passage = $this->passageService->finish($passage);
        } catch (DomainActionException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['passage' => $passage->fresh()]);
    }

    public function increment(Request $request): JsonResponse
    {
        return $this->applyDelta($request, 'increment');
    }

    public function decrement(Request $request): JsonResponse
    {
        return $this->applyDelta($request, 'decrement');
    }

    private function applyDelta(Request $request, string $direction): JsonResponse
    {
        $request->validate(['passage_id' => ['required', 'integer', 'exists:passages,id']]);

        $passage = Passage::findOrFail($request->input('passage_id'));
        $this->ensureCurrent($passage->athlete->competition_id);

        try {
            $passage = $direction === 'increment'
                ? $this->passageService->increment($passage, $request->user())
                : $this->passageService->decrement($passage, $request->user());
        } catch (DomainActionException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['repetitions' => $passage->repetitions]);
    }

    /** Only the competition of this régie (account or access code). */
    private function ensureCurrent(int $competitionId): void
    {
        abort_unless($competitionId === $this->currentCompetitionService->get()?->id, 404);
    }
}
