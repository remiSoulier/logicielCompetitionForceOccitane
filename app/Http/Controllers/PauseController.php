<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainActionException;
use App\Services\CurrentCompetitionService;
use App\Services\CurrentPlatformService;
use App\Services\PauseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Break between groups, driven from the régie page (admin and régie
 * accounts) and shown on the screens.
 */
class PauseController extends Controller
{
    public function __construct(
        private CurrentCompetitionService $currentCompetitionService,
        private PauseService $pauseService,
    ) {}

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['demarrer', 'suspendre', 'reprendre', 'ajuster', 'terminer'])],
            'minutes' => ['required_if:action,demarrer', 'integer', 'min:1', 'max:240'],
            'message' => ['nullable', 'string', 'max:120'],
            'secondes' => ['required_if:action,ajuster', 'integer', 'min:-3600', 'max:3600'],
        ]);
        $competition = $this->currentCompetitionService->getOrFail();
        // The break of this régie's platform.
        $platform = app(CurrentPlatformService::class)->get($competition);

        try {
            $competition = match ($data['action']) {
                'demarrer' => $this->pauseService->start($competition, (int) $data['minutes'], $data['message'] ?? null, $platform),
                'suspendre' => $this->pauseService->suspend($competition, $platform),
                'reprendre' => $this->pauseService->resume($competition, $platform),
                'ajuster' => $this->pauseService->adjust($competition, (int) $data['secondes'], $platform),
                'terminer' => $this->pauseService->end($competition, $platform),
            };
        } catch (DomainActionException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'pause' => $platform->fresh()->pauseState(),
            'serveurMaintenant' => now()->toIso8601ZuluString('millisecond'),
        ]);
    }
}
