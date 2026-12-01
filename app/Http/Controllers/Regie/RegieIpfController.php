<?php

namespace App\Http\Controllers\Regie;

use App\Events\CompetitionUpdated;
use App\Exceptions\DomainActionException;
use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Models\Competition;
use App\Models\Reattempt;
use App\Services\AttemptService;
use App\Services\CurrentCompetitionService;
use App\Services\IpfStateService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Régie of an IPF competition: declarations, the bar loaded (attempt
 * clock), the decision when the referees' tablets are not used, and jury
 * corrections. Every action answers with the new state.
 */
class RegieIpfController extends Controller
{
    public function __construct(
        private AttemptService $attemptService,
        private IpfStateService $ipfStateService,
        private CurrentCompetitionService $currentCompetitionService,
    ) {}

    public function state(): JsonResponse
    {
        return response()->json($this->ipfStateService->build($this->competition()));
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

    /** Jury / chief referee: the attempt is taken again (loading, spotter, refereeing error…). */
    public function reattempt(Request $request, Attempt $attempt): JsonResponse
    {
        $data = $request->validate([
            'motif' => ['required', Rule::in(array_keys(Reattempt::REASONS))],
            'charge' => ['nullable', 'numeric', 'min:0', 'max:1500'],
            'placement' => ['nullable', Rule::in(array_keys(Reattempt::PLACEMENTS))],
        ]);

        return $this->act($attempt, fn () => $this->attemptService->grantReattempt(
            $attempt, $data['motif'], isset($data['charge']) ? (float) $data['charge'] : null, $data['placement'] ?? null, $request->user()?->id,
        ));
    }

    public function correct(Request $request, Attempt $attempt): JsonResponse
    {
        $data = $request->validate(['valide' => ['required', 'boolean']]);

        return $this->act($attempt, fn () => $this->attemptService->correct($attempt, (bool) $data['valide']));
    }

    private function act(Attempt $attempt, Closure $action): JsonResponse
    {
        $competition = $this->competition();

        if ($attempt->athlete->competition_id !== $competition->id) {
            abort(404);
        }

        try {
            $action();
        } catch (DomainActionException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $competition->refresh();
        // Screens and the other régie devices reload the state.
        rescue(fn () => CompetitionUpdated::dispatch($competition));

        return response()->json($this->ipfStateService->build($competition));
    }

    private function competition(): Competition
    {
        $competition = $this->currentCompetitionService->getOrFail();
        abort_unless($competition->isIpf(), 404);

        return $competition;
    }
}
