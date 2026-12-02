<?php

namespace App\Services;

use App\Exceptions\DomainActionException;
use App\Models\Athlete;
use App\Models\Attempt;
use App\Models\Competition;
use App\Models\PassageGroup;
use App\Models\Platform;
use App\Models\Reattempt;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * IPF attempt engine: who lifts next, which weights may be declared, the
 * decisions and the totals. No screen here: the régie, the referees and the
 * screens (next steps) all go through this service.
 *
 * Order of the competition: lift by lift (squat, bench press, deadlift);
 * for each lift, flight by flight (the passage groups, in their order); in a
 * flight, round by round (every first attempt, then every second, then
 * every third). In a round: lightest weight first, then the lower lot
 * number.
 *
 * An attempt not declared yet counts at its default weight: the previous
 * one + 2.5 kg after a good lift, the same weight after a failure (IPF rule
 * when nothing is declared within the minute).
 */
class AttemptService
{
    public const ATTEMPTS_PER_LIFT = 3;

    /** Changes allowed: first attempts, and the third deadlift attempt. */
    public const MAX_CHANGES = 2;

    /** One minute to start the attempt, one minute to declare the next one. */
    public const CLOCK_SECONDS = 60;

    /** IPF: a lifter following themselves on an attempt to redo has four minutes. */
    public const FOLLOWING_CLOCK_SECONDS = 240;

    public function __construct(
        private PassageOrderService $passageOrderService,
        private WeighInService $weighInService,
    ) {}

    /**
     * Create the three attempts of every lift for every athlete (those
     * missing only): the second and third ones without a weight.
     */
    public function prepare(Competition $competition): void
    {
        $athletes = $competition->athletes()->where('statut', '!=', 'forfait')->with('attempts')->get();

        foreach ($athletes as $athlete) {
            foreach ($competition->lifts() as $lift) {
                foreach (range(1, self::ATTEMPTS_PER_LIFT) as $numero) {
                    if (! $athlete->attempts->contains(fn (Attempt $a) => $a->mouvement === $lift && $a->numero === $numero)) {
                        $athlete->attempts()->create(['mouvement' => $lift, 'numero' => $numero]);
                    }
                }
            }
        }
    }

    /**
     * Where the competition stands: the lift, the flight and the round being
     * lifted, and the attempts of that round still to do, in passage order
     * (the attempt on the platform first). Null when every attempt is done.
     *
     * Also gives the flight's athletes and, per athlete id, their attempts
     * of that lift (with their effective weight), for the flight sheet.
     *
     * @return array{lift: string, group: ?PassageGroup, round: int, attempts: Collection<int, Attempt>, athletes: Collection<int, Athlete>, sheet: Collection<int, Collection<int, Attempt>>}|null
     */
    public function queue(Competition $competition, ?Platform $platform = null): ?array
    {
        // One platform's flights (the first platform by default).
        $plan = $this->passageOrderService->plan($competition, $platform ?? $competition->platform())
            ->filter(fn (array $entry) => $entry['athletes']->isNotEmpty())
            ->values();

        $attempts = Attempt::query()
            ->whereIn('athlete_id', $plan->flatMap(fn (array $entry) => $entry['athletes']->pluck('id')))
            ->get()
            ->groupBy('athlete_id');

        foreach ($competition->lifts() as $lift) {
            foreach ($plan as $entry) {
                $byAthlete = $entry['athletes']->mapWithKeys(fn (Athlete $athlete) => [
                    $athlete->id => $attempts->get($athlete->id, collect())->where('mouvement', $lift)->sortBy('numero')->values(),
                ]);

                $pending = $byAthlete->flatten()->filter(fn (Attempt $a) => in_array($a->statut, ['a_venir', 'en_cours'], true));
                if ($pending->isEmpty()) {
                    continue;
                }

                $round = $pending->min('numero');
                $athletes = $entry['athletes']->keyBy('id');
                $byAthlete->each(fn (Collection $liftAttempts, int $athleteId) => $liftAttempts->each(function (Attempt $attempt) use ($athletes, $liftAttempts) {
                    $attempt->setRelation('athlete', $athletes[$attempt->athlete_id]);
                    $attempt->charge_effective = $this->effectiveCharge($attempt, $liftAttempts);
                }));

                $roundAttempts = $pending
                    ->where('numero', $round)
                    ->sortBy([
                        fn (Attempt $a, Attempt $b) => ($b->statut === 'en_cours') <=> ($a->statut === 'en_cours'),
                        // An attempt to redo: at once (« suite ») or at the end of the round (« fin »).
                        fn (Attempt $a, Attempt $b) => self::reattemptRank($a) <=> self::reattemptRank($b),
                        fn (Attempt $a, Attempt $b) => ($a->charge_effective ?? PHP_INT_MAX) <=> ($b->charge_effective ?? PHP_INT_MAX),
                        fn (Attempt $a, Attempt $b) => ($a->athlete->numero_tirage ?? PHP_INT_MAX) <=> ($b->athlete->numero_tirage ?? PHP_INT_MAX),
                        fn (Attempt $a, Attempt $b) => $a->athlete_id <=> $b->athlete_id,
                    ])
                    ->values();

                return [
                    'lift' => $lift, 'group' => $entry['group'], 'round' => $round, 'attempts' => $roundAttempts,
                    'athletes' => $entry['athletes'], 'sheet' => $byAthlete,
                ];
            }
        }

        return null;
    }

    /** The attempt to call next (or the one on the platform). */
    public function next(Competition $competition, ?Platform $platform = null): ?Attempt
    {
        return ($this->queue($competition, $platform)['attempts'] ?? null)?->first();
    }

    /** The platform where this attempt is the next one to call, if any. */
    private function platformCalling(Competition $competition, Attempt $attempt): ?Platform
    {
        return $competition->plateaux()->get()->first(fn (Platform $platform) => $this->next($competition, $platform)?->id === $attempt->id);
    }

    /**
     * Weight of an attempt: the declared one, or else the default one from
     * the previous attempt of the same lift (null while the previous attempt
     * is not decided, or for an undeclared first attempt).
     *
     * @param  Collection<int, Attempt>|null  $liftAttempts  the athlete's attempts of that lift
     */
    public function effectiveCharge(Attempt $attempt, ?Collection $liftAttempts = null): ?float
    {
        if ($attempt->charge !== null) {
            return (float) $attempt->charge;
        }

        $previous = $this->previous($attempt, $liftAttempts);

        return match ($previous?->statut) {
            'valide' => (float) $previous->charge + WeighInService::STEP,
            'refuse' => (float) $previous->charge,
            default => null,
        };
    }

    /**
     * Declare (or change) the weight of an attempt, with the IPF rules:
     * multiple of 2.5 kg; at least +2.5 kg after a good lift, at least the
     * same weight after a failure; the bar never goes down within a round;
     * first attempts may change twice until the flight starts the lift,
     * third deadlift attempts twice, other attempts not at all once declared.
     */
    public function declare(Attempt $attempt, float $charge): Attempt
    {
        return DB::transaction(function () use ($attempt, $charge) {
            $attempt = Attempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            $competition = $attempt->athlete->competition;

            if ($attempt->statut !== 'a_venir') {
                throw new DomainActionException('Cet essai est déjà passé ou en cours : sa charge ne peut plus changer.');
            }

            $this->weighInService->assertValidCharge($charge, $competition);

            // Nothing declared within the minute: the default weight applies,
            // and choosing another one is a change (third deadlift only).
            if ($attempt->charge === null && $attempt->annonce_avant?->isPast() && $competition->isEnCours()) {
                $default = $this->effectiveCharge($attempt);
                if ($default !== null && ! ($attempt->mouvement === 'deadlift' && $attempt->numero === self::ATTEMPTS_PER_LIFT)) {
                    throw new DomainActionException("Le délai d'une minute est passé : la charge par défaut (".WeighInService::format($default).' kg) s\'applique.');
                }
                $attempt->charge = $default;
            }

            $previous = $this->previous($attempt);
            if ($previous) {
                if (! in_array($previous->statut, ['valide', 'refuse'], true)) {
                    throw new DomainActionException("L'essai précédent n'est pas encore jugé.");
                }

                $minimum = (float) $previous->charge + ($previous->statut === 'valide' ? WeighInService::STEP : 0);
                if ($charge < $minimum) {
                    throw new DomainActionException($previous->statut === 'valide'
                        ? 'Après un essai réussi, la charge doit augmenter d\'au moins 2,5 kg (minimum '.WeighInService::format($minimum).' kg).'
                        : 'Après un essai raté, la charge ne peut pas baisser (minimum '.WeighInService::format($minimum).' kg).');
                }
            }

            // Changing a weight already declared (the weigh-in itself is free).
            $isChange = $attempt->charge !== null && (float) $attempt->charge !== $charge && $competition->isEnCours();
            if ($isChange) {
                $this->assertChangeAllowed($attempt, $competition);
            }

            $this->assertBarDoesNotGoDown($attempt, $competition, $charge);

            $attempt->charge = $charge;
            if ($isChange) {
                $attempt->changements++;
            }
            $attempt->save();

            return $attempt;
        });
    }

    /**
     * Call the attempt to the platform: it must be the next one, and its
     * weight is fixed (the default one if nothing was declared).
     */
    public function start(Attempt $attempt): Attempt
    {
        return DB::transaction(function () use ($attempt) {
            $competition = Competition::query()->whereKey($attempt->athlete->competition_id)->lockForUpdate()->firstOrFail();

            if (! $competition->isEnCours()) {
                throw new DomainActionException("La compétition n'est pas en cours.");
            }

            // The platform whose turn it is (each platform runs its own flights).
            $platform = $this->platformCalling($competition, $attempt);
            if (! $platform) {
                throw new DomainActionException("Ce n'est pas le tour de cet essai.");
            }

            if ($platform->essai_en_cours_id !== null) {
                throw new DomainActionException('Un essai est déjà en cours : il doit être jugé avant le suivant.');
            }

            $next = $this->next($competition, $platform);

            if ($next->charge_effective === null) {
                throw new DomainActionException("La charge de cet essai n'est pas connue.");
            }

            $attempt = Attempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            $attempt->update(['charge' => $next->charge_effective, 'statut' => 'en_cours']);
            $attempt->athlete->update(['statut' => 'en_cours']);
            $platform->update([
                'essai_en_cours_id' => $attempt->id,
                'athlete_en_cours_id' => $attempt->athlete_id,
                // Bar loaded: one minute to start the attempt (four for a
                // lifter following themselves on an attempt to redo).
                'horloge_fin' => now()->addSeconds($attempt->rejoue === 'suite' ? self::FOLLOWING_CLOCK_SECONDS : self::CLOCK_SECONDS),
                'pause_fin' => null, 'pause_restant' => null, 'pause_message' => null,
            ]);

            return $attempt;
        });
    }

    /**
     * Decision on the attempt on the platform, by the referees' tablets
     * (RefereeService) or entered by the table (« table »).
     */
    public function decide(Attempt $attempt, bool $good, string $by = 'table'): Attempt
    {
        $attempt = $this->decideLocked($attempt, $good, $by);

        // A good lift may beat records (validated later by the organiser).
        if ($good) {
            app(RecordService::class)->detect($attempt->fresh());
        }

        return $attempt;
    }

    private function decideLocked(Attempt $attempt, bool $good, string $by): Attempt
    {
        return DB::transaction(function () use ($attempt, $good, $by) {
            $attempt = Attempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            $competition = Competition::query()->whereKey($attempt->athlete->competition_id)->lockForUpdate()->firstOrFail();

            if ($attempt->statut !== 'en_cours') {
                throw new DomainActionException("Cet essai n'est pas en cours.");
            }

            $attempt->update(['statut' => $good ? 'valide' : 'refuse', 'decide_le' => now(), 'decide_par' => $by, 'rejoue' => null]);
            // The platform where it was being lifted.
            (Platform::where('essai_en_cours_id', $attempt->id)->first() ?? $competition->platform())
                ->update(['essai_en_cours_id' => null, 'athlete_en_cours_id' => null, 'horloge_fin' => null]);

            // One minute to declare the next attempt of the lift.
            Attempt::query()
                ->where('athlete_id', $attempt->athlete_id)
                ->where('mouvement', $attempt->mouvement)
                ->where('numero', $attempt->numero + 1)
                ->whereNull('charge')
                ->update(['annonce_avant' => now()->addSeconds(self::CLOCK_SECONDS)]);

            $athlete = $attempt->athlete;
            $remaining = $athlete->attempts()->whereIn('statut', ['a_venir', 'en_cours'])->exists();
            $athlete->update(['statut' => $remaining ? 'a_venir' : 'termine']);

            return $attempt;
        });
    }

    /**
     * IPF attempt to redo (wrongly loaded bar, spotter or loader error,
     * equipment, announcement, refereeing error): the decided attempt is
     * taken again at the correct weight, at the end of the round, or at once
     * (« suite ») for a record attempt and the last attempt of the last lift
     * (IPF technical rules 2026, § 3.2 (h) and 6.3.5). Its referee votes and
     * flagged records are withdrawn; the cancelled result is kept.
     */
    public function grantReattempt(Attempt $attempt, string $reason, ?float $charge = null, ?string $placement = null, ?int $userId = null): Attempt
    {
        return DB::transaction(function () use ($attempt, $reason, $charge, $placement, $userId) {
            $attempt = Attempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            $competition = Competition::query()->whereKey($attempt->athlete->competition_id)->lockForUpdate()->firstOrFail();

            if (! in_array($attempt->statut, ['valide', 'refuse'], true)) {
                throw new DomainActionException('Seul un essai déjà jugé peut être refait.');
            }
            if ($this->passageOrderService->platformFor($attempt->athlete)->essai_en_cours_id !== null) {
                throw new DomainActionException("Un essai est sur le plateau : jugez-le avant d'accorder un essai à refaire.");
            }

            $charge ??= (float) $attempt->charge;
            $placement ??= $this->defaultPlacement($attempt, $competition, $charge);

            Reattempt::create([
                'essai_id' => $attempt->id, 'user_id' => $userId,
                'ancienne_charge' => $attempt->charge, 'ancien_statut' => $attempt->statut,
                'nouvelle_charge' => $charge, 'motif' => $reason, 'placement' => $placement,
            ]);

            $attempt->decisions()->delete();
            app(RecordService::class)->retract($attempt);
            $attempt->update([
                'statut' => 'a_venir', 'charge' => $charge, 'decide_le' => null, 'decide_par' => null,
                'corrige' => false, 'rejoue' => $placement, 'refait' => $attempt->refait + 1,
            ]);
            $attempt->athlete->update(['statut' => 'a_venir']);

            return $attempt->fresh();
        });
    }

    /** At once for a record attempt or the third attempt of the last lift; else end of the round. */
    private function defaultPlacement(Attempt $attempt, Competition $competition, float $charge): string
    {
        $lifts = $competition->lifts();
        $lastAttempt = $attempt->numero === self::ATTEMPTS_PER_LIFT && $attempt->mouvement === end($lifts);

        return $lastAttempt || app(RecordService::class)->threatened($attempt, $charge)->isNotEmpty() ? 'suite' : 'fin';
    }

    private static function reattemptRank(Attempt $attempt): int
    {
        return ['suite' => 0, 'fin' => 2][$attempt->rejoue] ?? 1;
    }

    /**
     * Jury correction of a decision already given. An attempt of the same
     * lift declared since then is cleared when it no longer respects the
     * minimum weight (it falls back to its default weight).
     */
    public function correct(Attempt $attempt, bool $good): Attempt
    {
        $attempt = $this->correctLocked($attempt, $good);

        // The records follow the corrected decision.
        $good ? app(RecordService::class)->detect($attempt->fresh()) : app(RecordService::class)->retract($attempt);

        return $attempt;
    }

    private function correctLocked(Attempt $attempt, bool $good): Attempt
    {
        return DB::transaction(function () use ($attempt, $good) {
            $attempt = Attempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();

            if (! in_array($attempt->statut, ['valide', 'refuse'], true)) {
                throw new DomainActionException('Seul un essai déjà jugé peut être corrigé.');
            }

            if (($attempt->statut === 'valide') === $good) {
                return $attempt;
            }

            $attempt->update(['statut' => $good ? 'valide' : 'refuse', 'corrige' => true]);

            $following = Attempt::query()
                ->where('athlete_id', $attempt->athlete_id)
                ->where('mouvement', $attempt->mouvement)
                ->where('numero', $attempt->numero + 1)
                ->where('statut', 'a_venir')
                ->first();
            $minimum = (float) $attempt->charge + ($good ? WeighInService::STEP : 0);
            if ($following && $following->charge !== null && (float) $following->charge < $minimum) {
                $following->update(['charge' => null]);
            }

            return $attempt;
        });
    }

    /**
     * Best good lift of each lift of the competition, the total (null when a
     * lift has no good attempt: no total, « bomb out ») and whether all the
     * athlete's attempts are done.
     *
     * @return array{best: array<string, ?float>, total: ?float, termine: bool}
     */
    public function results(Athlete $athlete): array
    {
        $lifts = $athlete->competition->lifts();
        $attempts = $athlete->relationLoaded('attempts') ? $athlete->attempts : $athlete->attempts()->get();

        $best = collect($lifts)->mapWithKeys(function (string $lift) use ($attempts) {
            $good = $attempts->where('mouvement', $lift)->where('statut', 'valide');

            return [$lift => $good->isEmpty() ? null : (float) $good->max(fn (Attempt $a) => (float) $a->charge)];
        })->all();

        $done = collect($lifts)->every(fn (string $lift) => $attempts->where('mouvement', $lift)
            ->whereIn('statut', ['a_venir', 'en_cours'])->isEmpty());

        return [
            'best' => $best,
            // Provisional while attempts remain.
            'total' => in_array(null, $best, true) ? null : array_sum($best),
            'termine' => $done,
        ];
    }

    private function previous(Attempt $attempt, ?Collection $liftAttempts = null): ?Attempt
    {
        if ($attempt->numero <= 1) {
            return null;
        }

        if ($liftAttempts) {
            return $liftAttempts->firstWhere('numero', $attempt->numero - 1);
        }

        return Attempt::query()
            ->where('athlete_id', $attempt->athlete_id)
            ->where('mouvement', $attempt->mouvement)
            ->where('numero', $attempt->numero - 1)
            ->first();
    }

    private function assertChangeAllowed(Attempt $attempt, Competition $competition): void
    {
        if ($attempt->numero === 1) {
            if ($this->flightStartedLift($attempt, $competition)) {
                throw new DomainActionException('La vague a commencé ce mouvement : la première barre ne peut plus changer.');
            }
        } elseif (! ($attempt->mouvement === 'deadlift' && $attempt->numero === self::ATTEMPTS_PER_LIFT)) {
            throw new DomainActionException('Une fois annoncé, cet essai ne peut plus changer (seul le 3e essai de soulevé de terre peut changer).');
        }

        if ($attempt->changements >= self::MAX_CHANGES) {
            throw new DomainActionException('Les deux changements autorisés ont déjà été faits.');
        }
    }

    /**
     * Within the round being lifted, a weight already loaded cannot be
     * followed by a lighter one: the bar only goes up.
     */
    private function assertBarDoesNotGoDown(Attempt $attempt, Competition $competition, float $charge): void
    {
        $queue = $this->queue($competition);

        if (! $queue || $queue['lift'] !== $attempt->mouvement || $queue['round'] !== $attempt->numero
            || ! $queue['attempts']->contains('id', $attempt->id)) {
            return;
        }

        $loaded = Attempt::query()
            ->whereIn('athlete_id', $this->flightAthleteIds($competition, $queue['group']))
            ->where('mouvement', $attempt->mouvement)
            ->where('numero', $attempt->numero)
            ->whereIn('statut', ['en_cours', 'valide', 'refuse'])
            ->max('charge');

        if ($loaded !== null && $charge < (float) $loaded) {
            throw new DomainActionException('La barre ne redescend pas : ce tour est déjà passé à '.WeighInService::format((float) $loaded).' kg.');
        }
    }

    private function flightStartedLift(Attempt $attempt, Competition $competition): bool
    {
        $group = $this->passageOrderService->plan($competition)
            ->first(fn (array $entry) => $entry['athletes']->contains('id', $attempt->athlete_id))['group'] ?? null;

        return Attempt::query()
            ->whereIn('athlete_id', $this->flightAthleteIds($competition, $group))
            ->where('mouvement', $attempt->mouvement)
            ->where('statut', '!=', 'a_venir')
            ->exists();
    }

    /** Athletes of a flight (null = athletes without a group). */
    private function flightAthleteIds(Competition $competition, ?PassageGroup $group): Collection
    {
        $entry = $this->passageOrderService->plan($competition)
            ->first(fn (array $entry) => $entry['group']?->id === $group?->id);

        return $entry ? $entry['athletes']->pluck('id') : collect();
    }
}
