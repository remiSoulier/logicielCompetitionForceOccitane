<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Models\Competition;
use App\Models\Platform;
use App\Services\AttemptService;
use App\Services\CompetitionService;
use App\Services\CurrentCompetitionService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private CurrentCompetitionService $currentCompetitionService,
        private CompetitionService $competitionService,
    ) {}

    public function index(): View
    {
        $competition = $this->currentCompetitionService->get();

        if (! $competition) {
            return view('admin.dashboard', ['competition' => null]);
        }

        $athletes = $competition->athletes();

        $stats = [
            'total' => (clone $athletes)->count(),
            'passes' => (clone $athletes)->where('statut', 'termine')->count(),
            'restants' => (clone $athletes)->whereIn('statut', ['a_venir', 'en_cours'])->count(),
            'forfaits' => (clone $athletes)->where('statut', 'forfait')->count(),
        ];

        return view('admin.dashboard', [
            'competition' => $competition,
            'stats' => $stats,
            'currentAthlete' => $this->competitionService->getCurrentAthlete($competition),
            'nextAthlete' => $this->competitionService->getNextAthlete($competition),
            // Several platforms: what is happening on each one.
            'platforms' => $this->platforms($competition),
        ]);
    }

    /** @return list<array{nom: string, en_cours: ?string, prochain: ?string, pause: string, ecran: string}> */
    private function platforms(Competition $competition): array
    {
        $platforms = $competition->plateaux()->get();
        if ($platforms->count() < 2) {
            return [];
        }

        return $platforms->map(function (Platform $platform) use ($competition) {
            if ($competition->isIpf()) {
                $attempts = app(AttemptService::class);
                $current = $platform->essai_en_cours_id ? Attempt::with('athlete')->find($platform->essai_en_cours_id) : null;
                $next = $attempts->next($competition, $platform);
                $describe = fn (?Attempt $a) => $a ? $a->athlete->nomComplet().' · '.Competition::LIFTS[$a->mouvement].' '.$a->numero : null;
                [$now, $then] = [$describe($current), $describe($next?->statut === 'a_venir' ? $next : null)];
            } else {
                $now = $this->competitionService->getCurrentAthlete($competition, $platform)?->nomComplet();
                $then = $this->competitionService->getNextAthlete($competition, $platform)?->nomComplet();
            }

            return [
                'nom' => $platform->nom,
                'en_cours' => $now,
                'prochain' => $then,
                'pause' => $platform->pauseState()['statut'],
                'ecran' => $platform->publicRoute('live'),
            ];
        })->all();
    }
}
