<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreAgeCategoryRequest;
use App\Http\Requests\Admin\UpdateAgeCategoryRequest;
use App\Models\AgeCategory;
use App\Services\CurrentCompetitionService;
use Illuminate\Http\RedirectResponse;

class AgeCategoryController extends Controller
{
    public function __construct(private CurrentCompetitionService $currentCompetitionService)
    {
    }

    public function store(StoreAgeCategoryRequest $request): RedirectResponse
    {
        $competition = $this->currentCompetitionService->getOrFail();

        $data = $request->validated();
        $data['ordre'] ??= $competition->ageCategories()->max('ordre') + 1;

        $competition->ageCategories()->create($data);

        return back()->with('success', "Catégorie d'âge créée.");
    }

    public function update(UpdateAgeCategoryRequest $request, AgeCategory $ageCategory): RedirectResponse
    {
        $ageCategory->update($request->validated());

        return back()->with('success', "Catégorie d'âge mise à jour.");
    }

    public function destroy(AgeCategory $ageCategory): RedirectResponse
    {
        $ageCategory->delete();

        return back()->with('success', "Catégorie d'âge supprimée.");
    }
}
