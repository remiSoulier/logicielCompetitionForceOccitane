<?php

namespace App\Services;

use App\Events\CompetitionUpdated;
use App\Exceptions\DomainActionException;
use App\Models\Athlete;
use App\Models\Competition;
use Illuminate\Support\Facades\DB;

class CompetitionService
{
    public function start(Competition $competition): Competition
    {
        if (! $competition->isEnPreparation()) {
            throw new DomainActionException('Seule une compétition en préparation peut être démarrée.');
        }

        $competition->update(['statut' => 'en_cours']);

        CompetitionUpdated::dispatch($competition->fresh());

        return $competition;
    }

    public function close(Competition $competition): Competition
    {
        if ($competition->isTerminee()) {
            throw new DomainActionException('Cette compétition est déjà terminée.');
        }

        DB::transaction(function () use ($competition) {
            $competition->update([
                'statut' => 'terminee',
                'athlete_en_cours_id' => null,
            ]);
        });

        CompetitionUpdated::dispatch($competition->fresh());

        return $competition;
    }

    public function getCurrentAthlete(Competition $competition): ?Athlete
    {
        return $competition->athlete_en_cours_id
            ? $competition->athleteEnCours()->first()
            : null;
    }

    /**
     * Determine the next athlete to compete: lowest ordre_passage among
     * athletes still "a_venir", excluding forfaits and the current athlete.
     */
    public function getNextAthlete(Competition $competition): ?Athlete
    {
        return $competition->athletes()
            ->where('statut', 'a_venir')
            ->orderBy('ordre_passage')
            ->first();
    }

    public function getPreviousAthlete(Competition $competition): ?Athlete
    {
        return $competition->athletes()
            ->where('statut', 'termine')
            ->whereHas('passages', fn ($query) => $query->where('statut', 'termine'))
            ->orderByDesc('updated_at')
            ->first();
    }
}
