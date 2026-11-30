<?php

namespace App\Http\Controllers;

use App\Models\Competition;
use App\Services\CurrentCompetitionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ClassementController extends Controller
{
    public function __construct(private CurrentCompetitionService $currentCompetitionService) {}

    public function show(): View|RedirectResponse
    {
        $competition = $this->currentCompetitionService->get();

        // Former address: the ranking of the competition in progress, at its own address.
        if ($competition && ! request()->route('competitionPublique') instanceof Competition) {
            return redirect()->to($competition->publicRoute('classement'));
        }

        if ($competition?->isIpf()) {
            return view('classement.ipf', ['competition' => $competition]);
        }

        return view('classement.index', [
            'competition' => $competition,
            'weightCategories' => $competition?->weightCategories()->ordered()->get() ?? collect(),
            'ageCategories' => $competition?->ageCategories()->orderBy('ordre')->get() ?? collect(),
            'bars' => $competition?->bars()->ordered()->get() ?? collect(),
        ]);
    }
}
