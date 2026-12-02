<?php

namespace App\Services;

use App\Events\PassageFinished;
use App\Events\PassageStarted;
use App\Events\RankingUpdated;
use App\Events\RepetitionUpdated;
use App\Exceptions\DomainActionException;
use App\Models\Athlete;
use App\Models\Passage;
use App\Models\Platform;
use App\Models\RepetitionEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PassageService
{
    /**
     * Start a passage for the given athlete. The database is the source of
     * truth: the competition and athlete rows are locked to guarantee only
     * one passage can ever be "en_cours" at a time.
     */
    public function start(Athlete $athlete): Passage
    {
        $passage = DB::transaction(function () use ($athlete) {
            $competition = $athlete->competition()->lockForUpdate()->first();
            $athlete = Athlete::query()->whereKey($athlete->id)->lockForUpdate()->firstOrFail();

            if (! $competition->isEnCours()) {
                throw new DomainActionException("La compétition n'est pas en cours.");
            }

            if (! $competition->isMaxReps()) {
                throw new DomainActionException('Compétition IPF : les essais se lancent depuis la régie IPF.');
            }

            // The athlete's platform: one passage at a time on it.
            $platform = app(PassageOrderService::class)->platformFor($athlete);
            if ($platform->athlete_en_cours_id !== null) {
                throw new DomainActionException('Impossible de démarrer deux passages simultanément sur le même plateau.');
            }

            if ($athlete->statut === 'forfait') {
                throw new DomainActionException('Cet athlète est forfait et ne peut pas démarrer de passage.');
            }

            if ($athlete->statut === 'termine') {
                throw new DomainActionException('Cet athlète a déjà terminé son passage.');
            }

            if ($athlete->bar_id === null) {
                throw new DomainActionException("Aucune barre n'est choisie pour cet athlète.");
            }

            $passage = Passage::create([
                'athlete_id' => $athlete->id,
                'repetitions' => 0,
                'statut' => 'en_cours',
                'started_at' => now(),
            ]);

            $athlete->update(['statut' => 'en_cours']);
            // Starting the next passage ends the break between groups.
            $platform->update(['athlete_en_cours_id' => $athlete->id, 'pause_fin' => null, 'pause_restant' => null, 'pause_message' => null]);

            return $passage;
        }, 5);

        $this->broadcast(fn () => PassageStarted::dispatch($passage->fresh()));

        return $passage;
    }

    public function increment(Passage $passage, ?User $user = null): Passage
    {
        return $this->applyDelta($passage, +1, 'increment', $user);
    }

    public function decrement(Passage $passage, ?User $user = null): Passage
    {
        return $this->applyDelta($passage, -1, 'decrement', $user);
    }

    private function applyDelta(Passage $passage, int $delta, string $type, ?User $user): Passage
    {
        $passage = DB::transaction(function () use ($passage, $delta, $type, $user) {
            $locked = Passage::query()->whereKey($passage->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isEnCours()) {
                throw new DomainActionException("Aucun passage n'est actuellement en cours.");
            }

            if (! $locked->athlete->competition->isEnCours()) {
                throw new DomainActionException("La compétition n'est pas en cours.");
            }

            $ancienneValeur = $locked->repetitions;
            $nouvelleValeur = $ancienneValeur + $delta;

            if ($nouvelleValeur < 0) {
                throw new DomainActionException('Le compteur ne peut pas être inférieur à zéro.');
            }

            $locked->update(['repetitions' => $nouvelleValeur]);

            RepetitionEvent::create([
                'passage_id' => $locked->id,
                'user_id' => $user?->id,
                'type' => $type,
                'ancienne_valeur' => $ancienneValeur,
                'nouvelle_valeur' => $nouvelleValeur,
            ]);

            return $locked;
        }, 5);

        $this->broadcast(fn () => RepetitionUpdated::dispatch($passage->fresh()));

        return $passage;
    }

    public function finish(Passage $passage): Passage
    {
        $passage = DB::transaction(function () use ($passage) {
            $locked = Passage::query()->whereKey($passage->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isEnCours()) {
                throw new DomainActionException("Aucun passage n'est actuellement en cours.");
            }

            $athlete = Athlete::query()->whereKey($locked->athlete_id)->lockForUpdate()->firstOrFail();
            $competition = $athlete->competition()->lockForUpdate()->first();

            $locked->update([
                'statut' => 'termine',
                'finished_at' => now(),
            ]);

            $athlete->update(['statut' => 'termine']);
            Platform::where('competition_id', $competition->id)->where('athlete_en_cours_id', $athlete->id)->update(['athlete_en_cours_id' => null]);

            return $locked;
        }, 5);

        $this->broadcast(fn () => PassageFinished::dispatch($passage->fresh()));
        $this->broadcast(fn () => RankingUpdated::dispatch($passage->athlete->competition_id));

        return $passage;
    }

    /**
     * The database change is already committed when we broadcast: a Reverb
     * outage must not turn a successful action into an error on the régie
     * (the operator would click again and count a repetition twice). The
     * failure is logged and screens resync through the live API.
     */
    private function broadcast(callable $dispatch): void
    {
        rescue($dispatch);
    }
}
