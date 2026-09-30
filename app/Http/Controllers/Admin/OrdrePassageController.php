<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Athlete;
use App\Services\CurrentCompetitionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OrdrePassageController extends Controller
{
    public function __construct(private CurrentCompetitionService $currentCompetitionService)
    {
    }

    public function index(): View
    {
        $competition = $this->currentCompetitionService->getOrFail();

        return view('admin.ordre-passage.index', [
            'competition' => $competition,
            'athletes' => $competition->athletes()
                ->where('statut', '!=', 'forfait')
                ->with(['competitionCategory.weightCategory', 'competitionCategory.ageCategory'])
                ->orderBy('ordre_passage')
                ->get(),
        ]);
    }

    /**
     * Persist a full reorder coming from drag & drop: an ordered list of
     * athlete ids.
     */
    public function reorder(Request $request): JsonResponse
    {
        $request->validate([
            'athlete_ids' => ['required', 'array'],
            'athlete_ids.*' => ['integer', 'exists:athletes,id'],
        ]);

        DB::transaction(function () use ($request) {
            foreach ($request->input('athlete_ids') as $index => $athleteId) {
                Athlete::whereKey($athleteId)->update(['ordre_passage' => $index + 1]);
            }
        });

        return response()->json(['success' => true]);
    }

    public function up(Athlete $athlete): RedirectResponse
    {
        $this->swapWithNeighbor($athlete, 'up');

        return back();
    }

    public function down(Athlete $athlete): RedirectResponse
    {
        $this->swapWithNeighbor($athlete, 'down');

        return back();
    }

    private function swapWithNeighbor(Athlete $athlete, string $direction): void
    {
        DB::transaction(function () use ($athlete, $direction) {
            $query = Athlete::where('competition_id', $athlete->competition_id)
                ->where('statut', '!=', 'forfait');

            $neighbor = $direction === 'up'
                ? (clone $query)->where('ordre_passage', '<', $athlete->ordre_passage)->orderByDesc('ordre_passage')->first()
                : (clone $query)->where('ordre_passage', '>', $athlete->ordre_passage)->orderBy('ordre_passage')->first();

            if (! $neighbor) {
                return;
            }

            $athleteOrdre = $athlete->ordre_passage;
            $athlete->update(['ordre_passage' => $neighbor->ordre_passage]);
            $neighbor->update(['ordre_passage' => $athleteOrdre]);
        });
    }
}
