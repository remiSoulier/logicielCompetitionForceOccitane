<?php

namespace App\Services;

use App\Models\Athlete;
use App\Models\Competition;
use App\Models\Passage;
use App\Models\Platform;
use App\Support\Theme;

class LiveStateService
{
    public function __construct(
        private CompetitionService $competitionService,
        private PlateLoadingService $plateLoadingService,
        private PauseService $pauseService,
        private PassageOrderService $passageOrderService,
    ) {}

    /**
     * Build the full "current state of the world" payload. Used both by the
     * GET /api/competition/live endpoint and as the resync source of truth
     * for TV/Régie/Classement after a WebSocket reconnect.
     */
    public function build(Competition $competition, ?Platform $platform = null): array
    {
        // One platform (the first one by default).
        $platform ??= $competition->platform();
        $currentAthlete = $this->competitionService->getCurrentAthlete($competition, $platform);
        $currentPassage = $currentAthlete?->currentPassage();
        // The loaders prepare the bar for the next athlete while the one
        // after is shown at the bottom of their screen.
        [$nextAthlete, $followingAthlete] = $this->competitionService->getUpcomingAthletes($competition, 2, $platform)->pad(2, null)->all();
        $previousAthlete = $this->competitionService->getPreviousAthlete($competition, $platform);

        return [
            'competition' => $this->serializeCompetition($competition, $platform),
            'currentAthlete' => $this->serializeAthlete($currentAthlete),
            'currentPassage' => $currentPassage ? $this->serializePassage($currentPassage) : null,
            'nextAthlete' => $this->serializeAthlete($nextAthlete),
            'followingAthlete' => $this->serializeAthlete($followingAthlete),
            'previousAthlete' => $this->serializeAthlete($previousAthlete),
            'previousPassage' => ($previous = $previousAthlete?->currentPassage()) ? $this->serializePassage($previous) : null,
            // Group of the next athlete, announced during a break.
            'prochainGroupe' => $platform->hasPause() ? $this->pauseService->nextGroupName($competition, $platform) : null,
            // Screens count down from the end time: they correct their own clock with this one.
            'serveurMaintenant' => now()->toIso8601ZuluString('millisecond'),
        ];
    }

    /**
     * Warm-up room screen: the athlete on the bench and the next ones still
     * to lift, in passage order, each with their rank (1 = next) and group.
     */
    public function warmUp(Competition $competition, int $count, ?Platform $platform = null): array
    {
        $platform ??= $competition->platform();
        $current = $this->competitionService->getCurrentAthlete($competition, $platform);

        $waiting = $this->passageOrderService->plan($competition, $platform)
            ->flatMap(fn (array $entry) => $entry['athletes']->map(fn (Athlete $athlete) => [$athlete, $entry['group']?->nom]))
            ->filter(fn (array $pair) => $pair[0]->statut === 'a_venir')
            ->take($count)
            ->values()
            ->map(fn (array $pair, int $index) => $this->serializeAthlete($pair[0]) + ['rang' => $index + 1, 'groupe' => $pair[1]]);

        return [
            'competition' => $this->serializeCompetition($competition, $platform),
            'currentAthlete' => $this->serializeAthlete($current),
            'attente' => $waiting->all(),
            // Break countdown on the warm-up screen: group resuming, server clock.
            'prochainGroupe' => $platform->hasPause() ? $this->pauseService->nextGroupName($competition, $platform) : null,
            'serveurMaintenant' => now()->toIso8601ZuluString('millisecond'),
        ];
    }

    public function serializeCompetition(Competition $competition, ?Platform $platform = null): array
    {
        return [
            'id' => $competition->id,
            'nom' => $competition->nom,
            'date' => $competition->date?->toDateString(),
            'lieu' => $competition->lieu,
            'statut' => $competition->statut,
            'format' => $competition->format ?? 'max_reps',
            'mouvement' => $competition->mouvement ?? 'bench',
            'mouvement_libelle' => $competition->mouvementLabel(),
            // Screens show the rack settings only for the squat and the bench press.
            'rack' => $competition->usesRack(),
            'en_place' => $competition->enPlaceLabel(),
            'classement_general' => $competition->hasGeneralRanking(),
            // The break of the screen's platform (the first one by default).
            'pause' => ($platform ?? $competition->platform())->pauseState(),
            // Club name and colour of the organiser (online page, screens).
            'theme' => ['nom' => ($theme = Theme::of($competition->owner))->nom, 'couleur' => $theme->couleur],
        ];
    }

    public function serializeAthlete(?Athlete $athlete): ?array
    {
        if (! $athlete) {
            return null;
        }

        $athlete->loadMissing('weightCategory', 'ageCategory', 'bar', 'competition');

        return [
            'id' => $athlete->id,
            'nom' => $athlete->nom,
            'prenom' => $athlete->prenom,
            'nom_complet' => $athlete->nomComplet(),
            'club' => $athlete->club,
            'statut' => $athlete->statut,
            'weight_category' => $athlete->weightCategory?->displayName(),
            'age_category' => $athlete->ageCategory?->nom,
            'charge' => $athlete->bar ? (float) $athlete->bar->charge : null,
            'category_label' => $athlete->categoryLabel(),
            'hauteur_rack' => $athlete->hauteur_rack,
            'hauteur_securites' => $athlete->hauteur_securites,
            // Plates per side, for the loaders.
            'chargement' => $athlete->bar ? $this->plateLoadingService->perSide((float) $athlete->bar->charge, $athlete->competition) : null,
        ];
    }

    public function serializePassage(Passage $passage): array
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
