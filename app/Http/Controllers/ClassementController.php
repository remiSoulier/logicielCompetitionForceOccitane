<?php

namespace App\Http\Controllers;

use App\Services\CurrentCompetitionService;
use Illuminate\View\View;

class ClassementController extends Controller
{
    public function __construct(private CurrentCompetitionService $currentCompetitionService) {}

    public function show(): View
    {
        $competition = $this->currentCompetitionService->get();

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
