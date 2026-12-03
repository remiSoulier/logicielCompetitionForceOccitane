<?php

namespace App\Http\Controllers\Regie;

use App\Http\Controllers\Controller;
use App\Models\AccessCode;
use App\Services\AccessCodeService;
use App\Services\CurrentCompetitionService;
use App\Services\CurrentPlatformService;
use App\Services\PauseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class RegieController extends Controller
{
    public function __construct(
        private CurrentCompetitionService $currentCompetitionService,
        private PauseService $pauseService,
        private AccessCodeService $accessCodeService,
    ) {}

    public function index(): View|RedirectResponse
    {
        // A code of one half of the table opens its own page.
        $code = $this->accessCodeService->current();
        if ($code && $code->role !== AccessCode::ROLE_REGIE) {
            return redirect()->route($code->homeRoute());
        }

        return $this->page('complete');
    }

    /** IPF: the match sheet alone (next attempts declared at the table). */
    public function sheet(): View|RedirectResponse
    {
        return $this->page('feuille');
    }

    /** IPF: the platform alone (bar, clock, decision, round order, break). */
    public function platform(): View|RedirectResponse
    {
        return $this->page('passage');
    }

    private function page(string $mode): View|RedirectResponse
    {
        $competition = $this->currentCompetitionService->getOrFail();

        // The platform of this régie: the code's, or the tab chosen by the organiser.
        $platform = app(CurrentPlatformService::class)->get($competition);
        $platforms = ['platform' => $platform, 'platformChoices' => app(CurrentPlatformService::class)->choices($competition)];

        if (! $competition->isIpf()) {
            return $mode === 'complete' ? view('regie.index', [
                'competition' => $competition,
                // Text announced during a break when no message is given.
                'prochainGroupe' => $this->pauseService->nextGroupName($competition, $platform),
            ] + $platforms) : redirect()->route('regie.index');
        }

        return view('regie.ipf', $platforms + [
            'competition' => $competition,
            'mode' => $mode,
            'prochainGroupe' => $this->pauseService->nextGroupName($competition, $platform),
            // Tabs between the three pages, for the organiser and the full régie.
            'tabs' => $this->accessCodeService->current()?->role !== AccessCode::ROLE_FEUILLE
                && $this->accessCodeService->current()?->role !== AccessCode::ROLE_PASSAGE,
        ]);
    }
}
