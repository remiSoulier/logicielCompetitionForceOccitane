<?php

namespace App\Services;

use App\Models\Athlete;
use App\Models\Attempt;
use App\Models\Competition;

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
    ) {}

    public function build(Competition $competition): array
    {
        $queue = $this->attemptService->queue($competition);
        $current = $queue ? $queue['attempts']->firstWhere('statut', 'en_cours') : null;
        $next = $queue ? $queue['attempts']->firstWhere('statut', 'a_venir') : null;

        $last = Attempt::query()
            ->whereIn('statut', ['valide', 'refuse'])
            ->whereHas('athlete', fn ($q) => $q->where('competition_id', $competition->id))
            ->with('athlete')
            ->orderByDesc('decide_le')->orderByDesc('id')
            ->first();

        return [
            'competition' => $this->liveStateService->serializeCompetition($competition),
            'serveurMaintenant' => now()->toIso8601ZuluString('millisecond'),
            'horloge_fin' => $competition->horloge_fin?->toIso8601ZuluString('millisecond'),
            'termine' => $queue === null,
            'mouvement' => $queue['lift'] ?? null,
            'mouvement_libelle' => $queue ? Competition::LIFTS[$queue['lift']] : null,
            'vague' => $queue ? ($queue['group']?->nom ?? 'Sans groupe') : null,
            'tour' => $queue['round'] ?? null,
            'en_cours' => $current ? $this->serializeAttempt($current, $competition) : null,
            'prochain' => $next ? $this->serializeAttempt($next, $competition) : null,
            'ordre' => $queue ? $queue['attempts']->map(fn (Attempt $a) => $this->serializeAttempt($a, $competition))->values()->all() : [],
            'feuille' => $queue ? $this->sheet($queue) : [],
            'dernier' => $last ? $this->serializeAttempt($last, $competition) + [
                'lumieres' => $this->refereeService->lights($last, $competition),
                'decide_par' => $last->decide_par,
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
            'annonce_avant' => $attempt->annonce_avant?->toIso8601ZuluString('millisecond'),
            'rack' => $this->rack($athlete, $attempt->mouvement),
            'chargement' => $charge !== null ? $this->plateLoadingService->perSide($charge, $competition) : null,
        ];
    }

    /** Rack settings of the lift: squat and bench press only. */
    private function rack(Athlete $athlete, string $lift): ?array
    {
        return match ($lift) {
            'squat' => ['hauteur' => $athlete->hauteur_rack_squat, 'securites' => $athlete->hauteur_securites_squat],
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
                'lot' => $athlete->numero_tirage,
                'categorie' => $athlete->categoryLabel(),
                'essais' => $queue['sheet']->get($athlete->id, collect())
                    ->map(fn (Attempt $a) => $this->serializeAttempt($a, $competition))
                    ->values()->all(),
            ])
            ->values()->all();
    }
}
