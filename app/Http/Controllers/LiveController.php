<?php

namespace App\Http\Controllers;

use App\Services\CurrentCompetitionService;
use Illuminate\View\View;

class LiveController extends Controller
{
    public function __construct(private CurrentCompetitionService $currentCompetitionService) {}

    public function show(): View
    {
        return $this->ecran('salle');
    }

    /**
     * Screens: « salle » switches on its own between preparation, passage
     * and pause; the others stay on one state, one per OBS scene.
     */
    public function ecran(string $mode): View
    {
        $competition = $this->currentCompetitionService->get();

        // « passage » is a lower-third banner, made for an OBS overlay.
        if ($mode === 'passage') {
            return view('live.bandeau', ['competition' => $competition]);
        }

        return view('live.index', ['competition' => $competition, 'mode' => $mode]);
    }

    /**
     * Screen of the loaders and spotters: bar charge, rack and safety
     * heights of the athlete on the bench, and the next one at the bottom.
     */
    public function chargeurs(): View
    {
        return view('live.chargeurs', ['competition' => $this->currentCompetitionService->get()]);
    }

    /**
     * Warm-up room screen: the list of the next athletes waiting, kept up to
     * date live, so each one knows when to get ready.
     */
    public function chauffe(): View
    {
        return view('live.chauffe', ['competition' => $this->currentCompetitionService->get()]);
    }
}
