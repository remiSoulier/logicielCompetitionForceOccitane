<?php

namespace App\Http\Controllers\Regie;

use App\Http\Controllers\Controller;
use App\Services\CurrentCompetitionService;
use App\Services\PauseService;
use Illuminate\View\View;

class RegieController extends Controller
{
    public function __construct(
        private CurrentCompetitionService $currentCompetitionService,
        private PauseService $pauseService,
    ) {}

    public function index(): View
    {
        $competition = $this->currentCompetitionService->getOrFail();

        return view($competition->isIpf() ? 'regie.ipf' : 'regie.index', [
            'competition' => $competition,
            // Text announced during a break when no message is given.
            'prochainGroupe' => $this->pauseService->nextGroupName($competition),
        ]);
    }
}
