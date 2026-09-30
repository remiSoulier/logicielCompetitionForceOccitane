<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreWeightCategoryRequest;
use App\Http\Requests\Admin\UpdateWeightCategoryRequest;
use App\Models\WeightCategory;
use App\Services\CurrentCompetitionService;
use Illuminate\Http\RedirectResponse;

class WeightCategoryController extends Controller
{
    public function __construct(private CurrentCompetitionService $currentCompetitionService)
    {
    }

    public function store(StoreWeightCategoryRequest $request): RedirectResponse
    {
        $competition = $this->currentCompetitionService->getOrFail();

        $data = $request->validated();
        $data['ordre'] ??= $competition->weightCategories()->max('ordre') + 1;

        $competition->weightCategories()->create($data);

        return back()->with('success', 'Catégorie de poids créée.');
    }

    public function update(UpdateWeightCategoryRequest $request, WeightCategory $weightCategory): RedirectResponse
    {
        $weightCategory->update($request->validated());

        return back()->with('success', 'Catégorie de poids mise à jour.');
    }

    public function destroy(WeightCategory $weightCategory): RedirectResponse
    {
        $weightCategory->delete();

        return back()->with('success', 'Catégorie de poids supprimée.');
    }
}
