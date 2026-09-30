<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreAthleteRequest;
use App\Http\Requests\Admin\UpdateAthleteRequest;
use App\Models\Athlete;
use App\Models\Competition;
use App\Services\CategoryService;
use App\Services\CurrentCompetitionService;
use App\Services\PassageOrderService;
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
        private PassageOrderService $passageOrderService,
    ) {
    }

    public function index(Request $request): View
    {
        $competition = $this->currentCompetitionService->getOrFail();

        $athletes = $competition->athletes()
            ->with(['weightCategory', 'ageCategory', 'bar', 'passages'])
            ->when($request->filled('q'), function ($query) use ($request) {
                $search = $request->string('q');
                $query->where(function ($q) use ($search) {
                    $q->where('nom', 'like', "%{$search}%")
                        ->orWhere('prenom', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('weight_category_id'), fn ($query) => $query->where('weight_category_id', $request->input('weight_category_id')))
            ->when($request->filled('age_category_id'), fn ($query) => $query->where('age_category_id', $request->input('age_category_id')))
            ->when($request->filled('bar_id'), fn ($query) => $query->where('bar_id', $request->input('bar_id')))
            ->when($request->filled('statut'), fn ($query) => $query->where('statut', $request->input('statut')))
            ->when(in_array($request->input('sexe'), ['M', 'F'], true), fn ($query) => $query->where('sexe', $request->input('sexe')))
            ->get();

        // Position and group in the effective passage order (forfaits have none).
        $order = [];
        foreach ($this->passageOrderService->plan($competition) as $entry) {
            foreach ($entry['athletes'] as $athlete) {
                $order[$athlete->id] = ['position' => count($order) + 1, 'groupe' => $entry['group']?->nom];
            }
        }

        return view('admin.athletes.index', [
            'competition' => $competition,
            'athletes' => $athletes->sortBy(fn (Athlete $athlete) => $order[$athlete->id]['position'] ?? PHP_INT_MAX)->values(),
            'order' => $order,
            'weightCategories' => $competition->weightCategories()->ordered()->get(),
            'ageCategories' => $competition->ageCategories()->orderBy('ordre')->get(),
            'bars' => $competition->bars()->ordered()->get(),
            'filters' => $request->only(['q', 'sexe', 'weight_category_id', 'age_category_id', 'bar_id', 'statut']),
        ]);
    }

    public function create(): View
    {
        $competition = $this->currentCompetitionService->getOrFail();

        return view('admin.athletes.create', ['competition' => $competition] + $this->formOptions($competition));
    }

    public function store(StoreAthleteRequest $request): RedirectResponse
    {
        $competition = $this->currentCompetitionService->getOrFail();
        $data = $this->withDetectedCategories($request->validated(), $competition);
        $data['competition_id'] = $competition->id;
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
        ] + $this->formOptions($competition));
    }

    public function update(UpdateAthleteRequest $request, Athlete $athlete): RedirectResponse
    {
        $athlete->update($this->withDetectedCategories($request->validated(), $athlete->competition));

        return redirect()->route('admin.athletes.index')->with('success', 'Athlète mis à jour.');
    }

    /**
     * Options of the athlete form: categories for manual correction, and the
     * bars offered to each sex.
     */
    private function formOptions(Competition $competition): array
    {
        return [
            'weightCategories' => $competition->weightCategories()->ordered()->get(),
            'ageCategories' => $competition->ageCategories()->orderBy('ordre')->get(),
            'bars' => $competition->bars()->orderBy('charge')->get(),
        ];
    }

    /**
     * Fill each category left on "automatic detection" from bodyweight and
     * birth date. A manual choice by the admin always wins.
     */
    private function withDetectedCategories(array $data, Competition $competition): array
    {
        if (! empty($data['weight_category_id']) && ! empty($data['age_category_id'])) {
            return $data;
        }

        $detected = $this->categoryService->tryDetectCategory(
            (float) $data['poids'],
            $data['sexe'],
            Carbon::parse($data['date_naissance']),
            $competition
        );

        $data['weight_category_id'] = ($data['weight_category_id'] ?? null) ?: $detected['weight_category']?->id;
        $data['age_category_id'] = ($data['age_category_id'] ?? null) ?: $detected['age_category']?->id;

        return $data;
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
     * AJAX preview of the categories detected from the form's current values,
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
            'weight_category_id' => $result['weight_category']?->id,
            'weight_category' => $result['weight_category']?->displayName(),
            'age_category_id' => $result['age_category']?->id,
            'age_category' => $result['age_category']?->nom,
            'messages' => $result['messages'],
        ]);
    }
}
