<?php

namespace App\Services;

use App\Events\CompetitionUpdated;
use App\Exceptions\DomainActionException;
use App\Models\Athlete;
use App\Models\Competition;
use App\Models\Platform;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CompetitionService
{
    public function __construct(private PassageOrderService $passageOrderService) {}

    public function start(Competition $competition): Competition
    {
        if (! $competition->isEnPreparation()) {
            throw new DomainActionException('Seule une compétition en préparation peut être démarrée.');
        }

        if (! $competition->isRunnable()) {
            throw new DomainActionException("Le déroulé « {$competition->formatLabel()} » n'est pas encore disponible : les athlètes et la pesée peuvent être préparés, pas la compétition.");
        }

        // IPF: the three attempts of every lift, ready to be declared.
        if ($competition->isIpf()) {
            app(AttemptService::class)->prepare($competition);
        }

        $competition->update(['statut' => 'en_cours']);

        rescue(fn () => CompetitionUpdated::dispatch($competition->fresh()));

        return $competition;
    }

    public function close(Competition $competition): Competition
    {
        DB::transaction(function () use ($competition) {
            $locked = Competition::query()->whereKey($competition->id)->lockForUpdate()->firstOrFail();

            if ($locked->isTerminee()) {
                throw new DomainActionException('Cette compétition est déjà terminée.');
            }

            // Closing mid-passage would leave the passage and athlete stuck
            // "en_cours" forever: the régie must finish the passage first.
            if ($locked->plateaux()->whereNotNull('athlete_en_cours_id')->exists()) {
                throw new DomainActionException('Terminez le passage en cours avant de clôturer la compétition.');
            }

            $locked->update(['statut' => 'terminee']);
        });

        rescue(fn () => CompetitionUpdated::dispatch($competition->fresh()));

        return $competition;
    }

    public function getCurrentAthlete(Competition $competition, ?Platform $platform = null): ?Athlete
    {
        $platform ??= $competition->platform();

        return $platform->athlete_en_cours_id ? $platform->athleteEnCours()->first() : null;
    }

    /**
     * Determine the next athlete to compete: the first athlete still
     * "a_venir" in the passage order (groups, then bar, then manual order),
     * excluding forfaits and the current athlete.
     */
    public function getNextAthlete(Competition $competition, ?Platform $platform = null): ?Athlete
    {
        return $this->getUpcomingAthletes($competition, 1, $platform)->first();
    }

    /**
     * The next athletes still to lift, in passage order.
     */
    public function getUpcomingAthletes(Competition $competition, int $count, ?Platform $platform = null): Collection
    {
        // On one platform (the first one by default).
        return $this->passageOrderService->plan($competition, $platform ?? $competition->platform())
            ->flatMap(fn (array $entry) => $entry['athletes'])
            ->filter(fn (Athlete $athlete) => $athlete->statut === 'a_venir')
            ->take($count)
            ->values();
    }

    public function getPreviousAthlete(Competition $competition, ?Platform $platform = null): ?Athlete
    {
        $ids = $this->passageOrderService->plan($competition, $platform ?? $competition->platform())
            ->flatMap(fn (array $entry) => $entry['athletes']->pluck('id'));

        return $competition->athletes()
            ->whereIn('id', $ids)
            ->where('statut', 'termine')
            ->whereHas('passages', fn ($query) => $query->where('statut', 'termine'))
            ->orderByDesc('updated_at')
            ->first();
    }
}
