<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreBarRequest;
use App\Http\Requests\Admin\UpdateBarRequest;
use App\Models\Bar;
use App\Services\CurrentCompetitionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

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

        // A result was achieved with this charge: changing it would rewrite
        // the result and the ranking.
        if ((float) $data['charge'] !== (float) $bar->charge && ($competed = $bar->competedAthletes()->count())) {
            return back()->with('error', "La barre de {$bar->chargeFormatted()} kg est verrouillée : {$competed} athlète(s) ont déjà passé ou sont en cours de passage avec cette charge.");
        }

        $bar->update($data);

        return back()->with('success', 'Barre mise à jour.');
    }

    /**
     * Delete a bar. Athletes who chose it are moved to another bar of the
     * same sex ("transfer_to"), or left without a bar to be chosen again.
     * Refused once one of them has competed on it: their result would lose
     * the charge it was achieved with.
     */
    public function destroy(Request $request, Bar $bar): RedirectResponse
    {
        $data = $request->validate([
            'transfer_to' => [
                'nullable', 'integer',
                Rule::exists('bars', 'id')
                    ->where('competition_id', $bar->competition_id)
                    ->where('sexe', $bar->sexe)
                    ->whereNot('id', $bar->id),
            ],
        ], [
            'transfer_to.exists' => 'Choisissez une autre barre du même sexe.',
        ]);

        $competed = $bar->competedAthletes()->count();

        if ($competed > 0) {
            return back()->with('error', "Impossible de supprimer cette barre : {$competed} athlète(s) ont déjà passé ou sont en cours de passage avec.");
        }

        $target = isset($data['transfer_to']) ? Bar::find($data['transfer_to']) : null;

        $moved = DB::transaction(function () use ($bar, $target) {
            $moved = $bar->athletes()->update(['bar_id' => $target?->id]);
            $bar->delete();

            return $moved;
        });

        $message = match (true) {
            $moved === 0 => 'Barre supprimée.',
            $target !== null => "Barre supprimée. {$moved} athlète(s) transféré(s) sur la barre de {$target->chargeFormatted()} kg.",
            default => "Barre supprimée. {$moved} athlète(s) doivent choisir une nouvelle barre.",
        };

        return back()->with('success', $message);
    }
}
