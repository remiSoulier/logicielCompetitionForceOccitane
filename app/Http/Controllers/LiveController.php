<?php

namespace App\Http\Controllers;

use App\Models\Competition;
use App\Models\Platform;
use App\Services\CurrentCompetitionService;
use App\Services\CurrentPlatformService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class LiveController extends Controller
{
    public function __construct(private CurrentCompetitionService $currentCompetitionService) {}

    public function show(): View|RedirectResponse
    {
        return $this->legacyRedirect('live') ?? $this->ecran('salle');
    }

    /**
     * Screens: « salle » switches on its own between preparation, passage
     * and pause; the others stay on one state, one per OBS scene.
     */
    public function ecran(...$parameters): View|RedirectResponse
    {
        // /ecran/{mode} or /c/{code}/ecran/{mode}: the mode is the last parameter.
        $mode = end($parameters);
        if ($mode !== 'salle' && ($redirect = $this->legacyRedirect('ecran', ['mode' => $mode]))) {
            return $redirect;
        }

        $competition = $this->currentCompetitionService->get();

        // IPF: attempts, lights and clock instead of repetitions.
        if ($competition?->isIpf()) {
            return view($mode === 'passage' ? 'live.ipf-bandeau' : 'live.ipf', ['competition' => $competition, 'mode' => $mode, 'platform' => $this->platform($competition)]);
        }

        // « passage » is a lower-third banner, made for an OBS overlay.
        if ($mode === 'passage') {
            return view('live.bandeau', ['competition' => $competition, 'platform' => $this->platform($competition)]);
        }

        return view('live.index', ['competition' => $competition, 'mode' => $mode, 'platform' => $this->platform($competition)]);
    }

    /**
     * Screen of the loaders and spotters: bar charge, rack and safety
     * heights of the athlete on the bench, and the next one at the bottom.
     */
    public function chargeurs(): View|RedirectResponse
    {
        if ($redirect = $this->legacyRedirect('chargeurs')) {
            return $redirect;
        }

        $competition = $this->currentCompetitionService->get();

        return view($competition?->isIpf() ? 'live.ipf-chargeurs' : 'live.chargeurs', ['competition' => $competition, 'platform' => $this->platform($competition)]);
    }

    /**
     * Warm-up room screen: the list of the next athletes waiting, kept up to
     * date live, so each one knows when to get ready.
     */
    public function chauffe(): View|RedirectResponse
    {
        if ($redirect = $this->legacyRedirect('chauffe')) {
            return $redirect;
        }

        $competition = $this->currentCompetitionService->get();

        return view($competition?->isIpf() ? 'live.ipf-chauffe' : 'live.chauffe', ['competition' => $competition, 'platform' => $this->platform($competition)]);
    }

    /** The platform shown: its own address (/p/{n}), else the first one. */
    private function platform(?Competition $competition): ?Platform
    {
        return $competition ? app(CurrentPlatformService::class)->get($competition) : null;
    }

    /**
     * A former address (/live…) leads to the screen of the competition in
     * progress, at its own address (/c/{code}/live…), query string kept.
     */
    private function legacyRedirect(string $name, array $parameters = []): ?RedirectResponse
    {
        if (request()->route('competitionPublique') instanceof Competition) {
            return null;
        }

        $competition = $this->currentCompetitionService->get();

        return $competition
            ? redirect()->to($competition->publicRoute($name, $parameters + request()->query()))
            : null;
    }
}
