<?php

namespace App\Services;

use App\Models\Athlete;
use App\Models\Competition;

class LiveStateService
{
    public function __construct(private CompetitionService $competitionService)
    {
    }

    /**
     * Build the full "current state of the world" payload. Used both by the
     * GET /api/competition/live endpoint and as the resync source of truth
     * for TV/Régie/Classement after a WebSocket reconnect.
     */
    public function build(Competition $competition): array
    {
        $currentAthlete = $this->competitionService->getCurrentAthlete($competition);
        $currentPassage = $currentAthlete?->currentPassage();
        $nextAthlete = $this->competitionService->getNextAthlete($competition);
        $previousAthlete = $this->competitionService->getPreviousAthlete($competition);

        return [
            'competition' => $this->serializeCompetition($competition),
            'currentAthlete' => $this->serializeAthlete($currentAthlete),
            'currentPassage' => $currentPassage ? $this->serializePassage($currentPassage) : null,
            'nextAthlete' => $this->serializeAthlete($nextAthlete),
            'previousAthlete' => $this->serializeAthlete($previousAthlete),
        ];
    }

    public function serializeCompetition(Competition $competition): array
    {
        return [
            'id' => $competition->id,
            'nom' => $competition->nom,
            'date' => $competition->date?->toDateString(),
            'lieu' => $competition->lieu,
            'statut' => $competition->statut,
        ];
    }

    public function serializeAthlete(?Athlete $athlete): ?array
    {
        if (! $athlete) {
            return null;
        }

        $athlete->loadMissing('competitionCategory.weightCategory', 'competitionCategory.ageCategory');
        $category = $athlete->competitionCategory;

        return [
            'id' => $athlete->id,
            'nom' => $athlete->nom,
            'prenom' => $athlete->prenom,
            'nom_complet' => $athlete->nomComplet(),
            'club' => $athlete->club,
            'statut' => $athlete->statut,
            'weight_category' => $category?->weightCategory?->displayName(),
            'age_category' => $category?->ageCategory?->nom,
            'charge' => $category?->charge !== null ? (float) $category->charge : null,
            'category_label' => $category?->label(),
        ];
    }

    public function serializePassage(\App\Models\Passage $passage): array
    {
        return [
            'id' => $passage->id,
            'athlete_id' => $passage->athlete_id,
            'repetitions' => $passage->repetitions,
            'statut' => $passage->statut,
            'started_at' => $passage->started_at?->toIso8601String(),
            'finished_at' => $passage->finished_at?->toIso8601String(),
        ];
    }
}
