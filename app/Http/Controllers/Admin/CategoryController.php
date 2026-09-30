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
            'weightCategories' => $competition->weightCategories()->orderBy('ordre')->get(),
            'ageCategories' => $competition->ageCategories()->orderBy('ordre')->get(),
            'competitionCategories' => $competition->competitionCategories()
                ->with(['weightCategory', 'ageCategory'])
                ->orderBy('ordre')
                ->get(),
        ]);
    }
}
