<?php

namespace App\Http\Controllers\Regie;

use App\Events\CompetitionUpdated;
use App\Exceptions\DomainActionException;
use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Models\Competition;
use App\Services\AttemptService;
use App\Services\CurrentCompetitionService;
use App\Services\CurrentPlatformService;
use App\Services\IpfStateService;
use App\Services\PassageOrderService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Régie of an IPF competition: declarations, the bar loaded (attempt
 * clock) and the decision when the referees' tablets are not used (jury
 * corrections and attempts to redo: JuryController). Every action answers
 * with the new state.
 */
class RegieIpfController extends Controller
{
    public function __construct(
        private AttemptService $attemptService,
        private IpfStateService $ipfStateService,
        private CurrentCompetitionService $currentCompetitionService,
        private CurrentPlatformService $currentPlatformService,
        private PassageOrderService $passageOrderService,
    ) {}

    public function state(): JsonResponse
    {
        $competition = $this->competition();

        return response()->json($this->ipfStateService->build($competition, $this->currentPlatformService->get($competition)));
    }

    public function declare(Request $request, Attempt $attempt): JsonResponse
    {
        $data = $request->validate(['charge' => ['required', 'numeric']]);

        return $this->act($attempt, fn () => $this->attemptService->declare($attempt, (float) $data['charge']));
    }

    public function start(Attempt $attempt): JsonResponse
    {
        return $this->act($attempt, fn () => $this->attemptService->start($attempt));
    }

    public function decide(Request $request, Attempt $attempt): JsonResponse
    {
        $data = $request->validate(['valide' => ['required', 'boolean']]);

        return $this->act($attempt, fn () => $this->attemptService->decide($attempt, (bool) $data['valide']));
    }

    private function act(Attempt $attempt, Closure $action): JsonResponse
    {
        $competition = $this->competition();

        if ($attempt->athlete->competition_id !== $competition->id) {
            abort(404);
        }

        // This régie's platform only.
        $platform = $this->currentPlatformService->get($competition);
        $onPlatform = $platform->essai_en_cours_id === $attempt->id
            || $this->passageOrderService->platformFor($attempt->athlete)->id === $platform->id;
        abort_unless($onPlatform, 403, "Cet essai n'est pas sur ce plateau.");

        try {
            $action();
        } catch (DomainActionException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $competition->refresh();
        // Screens and the other régie devices reload the state.
        rescue(fn () => CompetitionUpdated::dispatch($competition));

        return response()->json($this->ipfStateService->build($competition, $platform->fresh()));
    }

    private function competition(): Competition
    {
        $competition = $this->currentCompetitionService->getOrFail();
        abort_unless($competition->isIpf(), 404);

        return $competition;
    }
}
