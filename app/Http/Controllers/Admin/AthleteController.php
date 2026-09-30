<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreAthleteRequest;
use App\Http\Requests\Admin\UpdateAthleteRequest;
use App\Models\Athlete;
use App\Services\CategoryService;
use App\Services\CurrentCompetitionService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AthleteController extends Controller
{
    public function __construct(
        private CurrentCompetitionService $currentCompetitionService,
        private CategoryService $categoryService,
    ) {
    }

    public function index(Request $request): View
    {
        $competition = $this->currentCompetitionService->getOrFail();

        $athletes = $competition->athletes()
            ->with(['competitionCategory.weightCategory', 'competitionCategory.ageCategory', 'passages'])
            ->when($request->filled('q'), function ($query) use ($request) {
                $search = $request->string('q');
                $query->where(function ($q) use ($search) {
                    $q->where('nom', 'like', "%{$search}%")
                        ->orWhere('prenom', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('weight_category_id'), fn ($query) => $query->whereHas(
                'competitionCategory',
                fn ($q) => $q->where('weight_category_id', $request->input('weight_category_id'))
            ))
            ->when($request->filled('age_category_id'), fn ($query) => $query->whereHas(
                'competitionCategory',
                fn ($q) => $q->where('age_category_id', $request->input('age_category_id'))
            ))
            ->when($request->filled('charge'), fn ($query) => $query->whereHas(
                'competitionCategory',
                fn ($q) => $q->where('charge', $request->input('charge'))
            ))
            ->when($request->filled('statut'), fn ($query) => $query->where('statut', $request->input('statut')))
            ->orderBy('ordre_passage')
            ->get();

        return view('admin.athletes.index', [
            'competition' => $competition,
            'athletes' => $athletes,
            'weightCategories' => $competition->weightCategories()->orderBy('ordre')->get(),
            'ageCategories' => $competition->ageCategories()->orderBy('ordre')->get(),
            'filters' => $request->only(['q', 'weight_category_id', 'age_category_id', 'charge', 'statut']),
        ]);
    }

    public function create(): View
    {
        $competition = $this->currentCompetitionService->getOrFail();

        return view('admin.athletes.create', [
            'competition' => $competition,
            'competitionCategories' => $competition->competitionCategories()
                ->with(['weightCategory', 'ageCategory'])
                ->orderBy('ordre')
                ->get(),
        ]);
    }

    public function store(StoreAthleteRequest $request): RedirectResponse
    {
        $competition = $this->currentCompetitionService->getOrFail();
        $data = $request->validated();
        $data['competition_id'] = $competition->id;

        if (empty($data['competition_category_id'])) {
            $result = $this->categoryService->tryDetectCategory(
                (float) $data['poids'],
                $data['sexe'],
                Carbon::parse($data['date_naissance']),
                $competition
            );
            $data['competition_category_id'] = $result['competition_category']?->id;
        }

        $data['ordre_passage'] = $competition->athletes()->max('ordre_passage') + 1;

        Athlete::create($data);

        return redirect()->route('admin.athletes.index')->with('success', 'Athlète créé.');
    }

    public function edit(Athlete $athlete): View
    {
        $competition = $athlete->competition;

        return view('admin.athletes.edit', [
            'athlete' => $athlete,
            'competition' => $competition,
            'competitionCategories' => $competition->competitionCategories()
                ->with(['weightCategory', 'ageCategory'])
                ->orderBy('ordre')
                ->get(),
        ]);
    }

    public function update(UpdateAthleteRequest $request, Athlete $athlete): RedirectResponse
    {
        $data = $request->validated();

        if (empty($data['competition_category_id'])) {
            $result = $this->categoryService->tryDetectCategory(
                (float) $data['poids'],
                $data['sexe'],
                Carbon::parse($data['date_naissance']),
                $athlete->competition
            );
            $data['competition_category_id'] = $result['competition_category']?->id;
        }

        $athlete->update($data);

        return redirect()->route('admin.athletes.index')->with('success', 'Athlète mis à jour.');
    }

    public function destroy(Athlete $athlete): RedirectResponse
    {
        $athlete->delete();

        return back()->with('success', 'Athlète supprimé.');
    }

    public function forfait(Athlete $athlete): RedirectResponse
    {
        if ($athlete->statut !== 'a_venir') {
            return back()->with('error', 'Seul un athlète à venir peut être déclaré forfait.');
        }

        $athlete->update(['statut' => 'forfait']);

        return back()->with('success', 'Athlète déclaré forfait.');
    }

    public function restore(Athlete $athlete): RedirectResponse
    {
        if (! $athlete->isForfait()) {
            return back()->with('error', "Cet athlète n'est pas forfait.");
        }

        $athlete->update(['statut' => 'a_venir']);

        return back()->with('success', 'Forfait annulé.');
    }

    /**
     * AJAX preview of the category detected from the form's current values,
     * used before the athlete is saved.
     */
    public function detectCategory(Request $request): JsonResponse
    {
        $request->validate([
            'poids' => ['required', 'numeric', 'min:0'],
            'sexe' => ['required', 'in:M,F'],
            'date_naissance' => ['required', 'date'],
        ]);

        $competition = $this->currentCompetitionService->getOrFail();

        $result = $this->categoryService->tryDetectCategory(
            (float) $request->input('poids'),
            $request->input('sexe'),
            Carbon::parse($request->input('date_naissance')),
            $competition
        );

        return response()->json([
            'success' => $result['success'],
            'message' => $result['message'],
            'competition_category_id' => $result['competition_category']?->id,
            'label' => $result['competition_category']?->label(),
            'charge' => $result['competition_category']?->chargeFormatted(),
        ]);
    }
}
