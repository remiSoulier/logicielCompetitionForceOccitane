<?php

namespace App\Services;

use App\Events\CompetitionUpdated;
use App\Exceptions\DomainActionException;
use App\Models\Athlete;
use App\Models\Competition;
use Illuminate\Support\Facades\DB;

/**
 * Break between two groups, driven from the « Pause » page. Every change is
 * broadcast: the display screens count down on their own from the end time.
 */
class PauseService
{
    public function __construct(private PassageOrderService $passageOrderService) {}

    public function start(Competition $competition, int $minutes, ?string $message): Competition
    {
        return $this->change($competition, function (Competition $competition) use ($minutes, $message) {
            if ($competition->isTerminee()) {
                throw new DomainActionException('La compétition est terminée.');
            }

            return ['pause_fin' => now()->addMinutes($minutes), 'pause_restant' => null, 'pause_message' => $message];
        });
    }

    /** Stop the countdown, keeping the time left. */
    public function suspend(Competition $competition): Competition
    {
        return $this->change($competition, function (Competition $competition) {
            if ($competition->platform()->pause_fin === null) {
                throw new DomainActionException('Le minuteur n\'est pas en marche.');
            }

            return ['pause_fin' => null, 'pause_restant' => $competition->pauseState()['restant']];
        });
    }

    public function resume(Competition $competition): Competition
    {
        return $this->change($competition, function (Competition $competition) {
            $platform = $competition->platform();
            if ($platform->pause_restant === null) {
                throw new DomainActionException('Le minuteur n\'est pas arrêté.');
            }

            return ['pause_fin' => now()->addSeconds($platform->pause_restant), 'pause_restant' => null];
        });
    }

    /** Add (or remove, when negative) time; never below zero. */
    public function adjust(Competition $competition, int $seconds): Competition
    {
        return $this->change($competition, function (Competition $competition) use ($seconds) {
            if (! $competition->hasPause()) {
                throw new DomainActionException('Aucune pause en cours.');
            }

            $remaining = max(0, $competition->pauseState()['restant'] + $seconds);

            return $competition->platform()->pause_fin !== null
                ? ['pause_fin' => now()->addSeconds($remaining)]
                : ['pause_restant' => $remaining];
        });
    }

    public function end(Competition $competition): Competition
    {
        return $this->change($competition, fn () => ['pause_fin' => null, 'pause_restant' => null, 'pause_message' => null]);
    }

    /**
     * Group of the next athlete to lift: "Reprise avec le Groupe 2".
     */
    public function nextGroupName(Competition $competition): ?string
    {
        // IPF: the flight about to lift (the next lift may restart with the first flight).
        if ($competition->isIpf()) {
            $queue = app(AttemptService::class)->queue($competition);

            return $queue ? ($queue['group']?->nom ?? 'Sans groupe') : null;
        }

        foreach ($this->passageOrderService->plan($competition) as $entry) {
            if ($entry['athletes']->contains(fn (Athlete $athlete) => $athlete->statut === 'a_venir')) {
                return $entry['group']?->nom;
            }
        }

        return null;
    }

    private function change(Competition $competition, callable $changes): Competition
    {
        $competition = DB::transaction(function () use ($competition, $changes) {
            $locked = Competition::query()->whereKey($competition->id)->lockForUpdate()->firstOrFail();
            // The break is on the platform.
            $locked->platform()->update($changes($locked));

            return $locked;
        });

        rescue(fn () => CompetitionUpdated::dispatch($competition));

        return $competition;
    }
}
