<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CurrentCompetitionService;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function __construct(private CurrentCompetitionService $currentCompetitionService)
    {
    }

    public function index(): View
    {
        $competition = $this->currentCompetitionService->getOrFail();

        return view('admin.categories.index', [
            'competition' => $competition,
            'weightCategories' => $competition->weightCategories()->ordered()->get(),
            'ageCategories' => $competition->ageCategories()->orderBy('ordre')->get(),
            'barsBySexe' => $competition->bars()
                ->withCount(['athletes', 'competedAthletes'])
                ->orderBy('charge')
                ->get()
                ->groupBy('sexe'),
        ]);
    }
}
