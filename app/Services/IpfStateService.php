<?php

namespace App\Services;

use App\Models\Athlete;
use App\Models\Attempt;
use App\Models\Competition;
use App\Models\Platform;

/**
 * State of an IPF competition for the régie (and the screens): the lift,
 * flight and round being lifted, the attempt on the platform, the order of
 * the round and the flight sheet (three attempts per athlete).
 */
class IpfStateService
{
    public function __construct(
        private AttemptService $attemptService,
        private PlateLoadingService $plateLoadingService,
        private LiveStateService $liveStateService,
        private RefereeService $refereeService,
        private RecordService $recordService,
    ) {}

    public function build(Competition $competition, ?Platform $platform = null): array
    {
        // One platform (the first one by default): its flights, clock and last decision.
        $platform ??= $competition->platform();
        $queue = $this->attemptService->queue($competition, $platform);
        $athleteIds = app(PassageOrderService::class)->plan($competition, $platform)->flatMap(fn (array $entry) => $entry['athletes']->pluck('id'));
        $current = $queue ? $queue['attempts']->firstWhere('statut', 'en_cours') : null;
        $waiting = $queue ? $queue['attempts']->where('statut', 'a_venir')->values() : collect();
        $next = $waiting->first();

        $last = Attempt::query()
            ->whereIn('statut', ['valide', 'refuse'])
            ->whereIn('athlete_id', $athleteIds)
            ->with('athlete')
            ->orderByDesc('decide_le')->orderByDesc('id')
            ->first();

        return [
            'competition' => $this->liveStateService->serializeCompetition($competition, $platform),
            'serveurMaintenant' => now()->toIso8601ZuluString('millisecond'),
            'horloge_fin' => $platform->horloge_fin?->toIso8601ZuluString('millisecond'),
            'termine' => $queue === null,
            'mouvement' => $queue['lift'] ?? null,
            'mouvement_libelle' => $queue ? Competition::LIFTS[$queue['lift']] : null,
            'vague' => $queue ? ($queue['group']?->nom ?? 'Sans groupe') : null,
            'tour' => $queue['round'] ?? null,
            'en_cours' => $current ? $this->serializeAttempt($current, $competition) + $this->records($current, $competition) : null,
            'prochain' => $next ? $this->serializeAttempt($next, $competition) + $this->records($next, $competition) : null,
            // The attempts after the next one in this round (loaders, warm-up room).
            'suivants' => $waiting->slice(1, 3)->map(fn (Attempt $a) => $this->serializeAttempt($a, $competition))->values()->all(),
            // Announced during a break: the flight about to lift.
            // No group: « Reprise de la compétition » (not « Reprise avec Sans groupe »).
            'prochainGroupe' => $queue['group']?->nom ?? null,
            'lifts' => $competition->lifts(),
            'ordre' => $queue ? $queue['attempts']->map(fn (Attempt $a) => $this->serializeAttempt($a, $competition))->values()->all() : [],
            'feuille' => $queue ? $this->sheet($queue) : [],
            'dernier' => $last ? $this->serializeAttempt($last, $competition) + $this->records($last, $competition) + [
                'lumieres' => $this->refereeService->lights($last, $competition),
                'decide_par' => $last->decide_par,
                'decide_le' => $last->decide_le?->toIso8601ZuluString('millisecond'),
            ] : null,
            // Referees' tablets: positions, and which ones voted on the
            // attempt on the platform (the colours stay hidden until all are in).
            'arbitres' => [
                'postes' => $competition->refereePosts(),
                'connectes' => $this->refereeService->takenPosts($competition),
                'votes' => $current ? array_values(array_intersect($competition->refereePosts(), $current->decisions()->pluck('poste')->all())) : [],
            ],
        ];
    }

    public function serializeAttempt(Attempt $attempt, Competition $competition): array
    {
        $athlete = $attempt->athlete;
        $athlete->setRelation('competition', $competition);
        $charge = $attempt->charge_effective ?? ($attempt->charge !== null ? (float) $attempt->charge : null);

        return [
            'id' => $attempt->id,
            'athlete_id' => $athlete->id,
            'nom_complet' => $athlete->nomComplet(),
            'prenom' => $athlete->prenom,
            'nom' => $athlete->nom,
            'club' => $athlete->club,
            'lot' => $athlete->numero_tirage,
            'categorie' => $athlete->categoryLabel(),
            'mouvement' => $attempt->mouvement,
            'numero' => $attempt->numero,
            // Declared weight (null = default weight).
            'charge' => $attempt->charge !== null ? (float) $attempt->charge : null,
            'charge_effective' => $charge,
            'statut' => $attempt->statut,
            'corrige' => (bool) $attempt->corrige,
            // Attempt to redo: « fin » (end of the round) or « suite » (at once); times redone.
            'rejoue' => $attempt->rejoue,
            'refait' => (int) $attempt->refait,
            'annonce_avant' => $attempt->annonce_avant?->toIso8601ZuluString('millisecond'),
            'rack' => $this->rack($athlete, $attempt->mouvement),
            'chargement' => $charge !== null ? $this->plateLoadingService->perSide($charge, $competition) : null,
        ];
    }

    /**
     * Best good lift of each lift, the provisional total (sum of the best
     * lifts so far) and « sans total » once a lift is over without a good
     * attempt (bomb out).
     */
    private function provisional(Athlete $athlete): array
    {
        $best = $this->attemptService->results($athlete)['best'];
        $bombOut = collect($best)->contains(fn (?float $kg, string $lift) => $kg === null
            && $athlete->attempts->where('mouvement', $lift)->whereIn('statut', ['a_venir', 'en_cours'])->isEmpty()
            && $athlete->attempts->where('mouvement', $lift)->isNotEmpty());
        $sum = collect($best)->filter()->sum();

        return [
            'meilleurs' => $best,
            'total' => $bombOut || $sum == 0 ? null : (float) $sum,
            'sans_total' => $bombOut,
        ];
    }

    /**
     * Records of an attempt: those its weight would beat (before the lift),
     * or those it beat (good lift). « (non officiel) » above the level of
     * the competition.
     */
    private function records(Attempt $attempt, Competition $competition): array
    {
        $attempt->athlete->setRelation('competition', $competition);

        if ($attempt->statut === 'valide') {
            return ['records' => $this->recordService->beatenLabels($attempt), 'records_battus' => true];
        }

        if ($attempt->statut === 'refuse') {
            return ['records' => [], 'records_battus' => false];
        }

        $charge = $attempt->charge_effective ?? ($attempt->charge !== null ? (float) $attempt->charge : null);

        return ['records' => $this->recordService->labels($this->recordService->threatened($attempt, $charge), $competition), 'records_battus' => false];
    }

    /** Rack settings of the lift: squat (height only, no safeties) and bench press. */
    private function rack(Athlete $athlete, string $lift): ?array
    {
        return match ($lift) {
            'squat' => ['hauteur' => $athlete->hauteur_rack_squat, 'securites' => null],
            'bench' => ['hauteur' => $athlete->hauteur_rack, 'securites' => $athlete->hauteur_securites],
            default => null,
        };
    }

    /**
     * The flight sheet for the lift being lifted: every athlete of the
     * flight (by lot number) with their three attempts.
     */
    private function sheet(array $queue): array
    {
        $competition = $queue['athletes']->first()?->competition;

        return $queue['athletes']
            ->sortBy(fn (Athlete $athlete) => [$athlete->numero_tirage ?? PHP_INT_MAX, $athlete->id])
            ->map(fn (Athlete $athlete) => [
                'id' => $athlete->id,
                'nom_complet' => $athlete->nomComplet(),
                'prenom' => $athlete->prenom,
                'nom' => $athlete->nom,
                'lot' => $athlete->numero_tirage,
                'categorie' => $athlete->categoryLabel(),
                'essais' => $queue['sheet']->get($athlete->id, collect())
                    ->map(fn (Attempt $a) => $this->serializeAttempt($a, $competition))
                    ->values()->all(),
                // Best lifts so far and the provisional total (null: a lift without a good attempt).
                ...$this->provisional($athlete),
            ])
            ->values()->all();
    }
}
