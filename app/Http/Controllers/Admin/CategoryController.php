<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CategoryGridService;
use App\Services\CategoryService;
use App\Services\CurrentCompetitionService;
use App\Support\CategoryGrids;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function __construct(
        private CurrentCompetitionService $currentCompetitionService,
        private CategoryService $categoryService,
    ) {}

    public function index(): View
    {
        $competition = $this->currentCompetitionService->getOrFail();

        return view('admin.categories.index', [
            'competition' => $competition,
            'grids' => CategoryGrids::options(),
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
     * Import a federation grid: its categories are added to the existing
     * ones, then the athletes are recategorised.
     */
    public function importGrid(Request $request, CategoryGridService $grids): RedirectResponse
    {
        $data = $request->validate(['grille' => ['required', Rule::in(array_keys(CategoryGrids::GRIDS))]]);
        $result = $grids->import($this->currentCompetitionService->getOrFail(), $data['grille']);

        return back()->with('success', 'Grille « '.CategoryGrids::GRIDS[$data['grille']]['nom']." » importée : {$result['poids']} catégorie(s) de poids et {$result['ages']} d'âge ajoutée(s)"
            .($result['athletes'] ? ", {$result['athletes']} athlète(s) recatégorisé(s)." : '.'));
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
