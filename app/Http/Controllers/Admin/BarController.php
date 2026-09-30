<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreBarRequest;
use App\Http\Requests\Admin\UpdateBarRequest;
use App\Models\Bar;
use App\Services\CurrentCompetitionService;
use Illuminate\Http\RedirectResponse;

class BarController extends Controller
{
    public function __construct(private CurrentCompetitionService $currentCompetitionService)
    {
    }

    public function store(StoreBarRequest $request): RedirectResponse
    {
        $competition = $this->currentCompetitionService->getOrFail();

        $data = $request->validated();
        $data['ordre'] ??= $competition->bars()->max('ordre') + 1;

        $competition->bars()->create($data);

        return back()->with('success', 'Barre ajoutée.');
    }

    public function update(UpdateBarRequest $request, Bar $bar): RedirectResponse
    {
        $data = $request->validated();

        // Changing the sex would leave registered athletes on a bar that is
        // no longer offered to them.
        if ($data['sexe'] !== $bar->sexe && $bar->athletes()->exists()) {
            return back()->with('error', 'Des athlètes ont choisi cette barre : son sexe ne peut plus être modifié.');
        }

        $bar->update($data);

        return back()->with('success', 'Barre mise à jour.');
    }

    public function destroy(Bar $bar): RedirectResponse
    {
        if ($count = $bar->athletes()->count()) {
            return back()->with('error', "Impossible de supprimer cette barre : {$count} athlète(s) l'ont choisie.");
        }

        $bar->delete();

        return back()->with('success', 'Barre supprimée.');
    }
}
