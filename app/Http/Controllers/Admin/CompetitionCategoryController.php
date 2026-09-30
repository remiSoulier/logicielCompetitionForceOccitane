<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCompetitionCategoryRequest;
use App\Http\Requests\Admin\UpdateCompetitionCategoryRequest;
use App\Models\CompetitionCategory;
use App\Services\CurrentCompetitionService;
use Illuminate\Http\RedirectResponse;

class CompetitionCategoryController extends Controller
{
    public function __construct(private CurrentCompetitionService $currentCompetitionService)
    {
    }

    public function store(StoreCompetitionCategoryRequest $request): RedirectResponse
    {
        $competition = $this->currentCompetitionService->getOrFail();

        $data = $request->validated();
        $data['ordre'] ??= $competition->competitionCategories()->max('ordre') + 1;

        $competition->competitionCategories()->create($data);

        return back()->with('success', 'Catégorie de compétition créée.');
    }

    public function update(UpdateCompetitionCategoryRequest $request, CompetitionCategory $category): RedirectResponse
    {
        $category->update($request->validated());

        return back()->with('success', 'Catégorie de compétition mise à jour.');
    }

    public function destroy(CompetitionCategory $category): RedirectResponse
    {
        $category->delete();

        return back()->with('success', 'Catégorie de compétition supprimée.');
    }
}
