<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CategoryService;
use App\Services\CurrentCompetitionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function __construct(
        private CurrentCompetitionService $currentCompetitionService,
        private CategoryService $categoryService,
    ) {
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
            // Automatic categories that no longer match (after a change of bounds).
            'outdated' => $this->categoryService->outdatedAthletes($competition),
        ]);
    }

    /**
     * Recompute every automatic category; manual corrections are kept.
     */
    public function recalculate(): RedirectResponse
    {
        $count = $this->categoryService->recalculate($this->currentCompetitionService->getOrFail());

        return back()->with('success', $count
            ? "{$count} athlète(s) reclassé(s). Les catégories corrigées à la main n'ont pas été modifiées."
            : 'Toutes les catégories automatiques étaient déjà à jour.');
    }
}
