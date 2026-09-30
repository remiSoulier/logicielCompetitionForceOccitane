<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CompetitionService;
use App\Services\CurrentCompetitionService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private CurrentCompetitionService $currentCompetitionService,
        private CompetitionService $competitionService,
    ) {
    }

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
        ]);
    }
}
