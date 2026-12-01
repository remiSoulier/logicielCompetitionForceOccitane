<?php

namespace App\Http\Controllers\Admin;

use App\Events\CompetitionUpdated;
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
use Illuminate\Support\Collection;
use Illuminate\View\View;

class AthleteController extends Controller
{
    public function __construct(
        private CurrentCompetitionService $currentCompetitionService,
        private CategoryService $categoryService,
        private PassageOrderService $passageOrderService,
    ) {}

    public function index(Request $request): View
    {
        $competition = $this->currentCompetitionService->getOrFail();

        $athletes = $competition->athletes()
            ->with(['weightCategory', 'ageCategory', 'bar', 'passages'])
            // IPF: attempts already decided (a forfait then is an « abandon »).
            ->withCount(['attempts as essais_juges' => fn ($q) => $q->whereIn('statut', ['valide', 'refuse'])])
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
        foreach ($this->passageOrderService->plan($competition) as $groupIndex => $entry) {
            foreach ($entry['athletes'] as $athlete) {
                $order[$athlete->id] = [
                    'position' => count($order) + 1,
                    'groupe' => $entry['group']?->nom,
                    'groupe_index' => $entry['group'] ? $groupIndex : PHP_INT_MAX,
                ];
            }
        }

        $sort = array_key_exists($request->input('sort'), self::SORTS) ? $request->input('sort') : 'position';
        $direction = in_array($request->input('dir'), ['asc', 'desc'], true) ? $request->input('dir') : self::SORTS[$sort];

        return view('admin.athletes.index', [
            'competition' => $competition,
            'athletes' => $this->sortAthletes($athletes, $order, $sort, $direction),
            'order' => $order,
            'sort' => $sort,
            'direction' => $direction,
            'sorts' => self::SORTS,
            'weightCategories' => $competition->weightCategories()->ordered()->get(),
            'ageCategories' => $competition->ageCategories()->orderBy('ordre')->get(),
            'bars' => $competition->bars()->ordered()->get(),
            'filters' => $request->only(['q', 'sexe', 'weight_category_id', 'age_category_id', 'bar_id', 'statut']),
        ]);
    }

    /**
     * Sortable columns of the athlete list, with their default direction.
     */
    private const SORTS = [
        'position' => 'asc',
        'nom' => 'asc',
        'age' => 'asc',
        'sexe' => 'asc',
        'poids' => 'asc',
        'barre' => 'asc',
        'groupe' => 'asc',
        'statut' => 'asc',
        'reps' => 'desc',
    ];

    /**
     * Sort by the chosen column; ties keep the passage order.
     */
    private function sortAthletes(Collection $athletes, array $order, string $sort, string $direction): Collection
    {
        $position = fn (Athlete $athlete) => $order[$athlete->id]['position'] ?? PHP_INT_MAX;

        // null = value missing (no category, no bar, no group): always last.
        $key = match ($sort) {
            'nom' => fn (Athlete $a) => [mb_strtolower($a->nom), mb_strtolower($a->prenom)],
            'age' => fn (Athlete $a) => $a->ageCategory?->ordre,
            'sexe' => fn (Athlete $a) => $a->sexe === 'F' ? 0 : 1,
            'poids' => fn (Athlete $a) => $a->weightCategory?->sortKey(),
            'barre' => fn (Athlete $a) => $a->bar ? [$a->bar->sexe === 'F' ? 0 : 1, (float) $a->bar->charge] : null,
            'groupe' => fn (Athlete $a) => isset($order[$a->id]['groupe']) ? $order[$a->id]['groupe_index'] : null,
            'statut' => fn (Athlete $a) => ['en_cours' => 0, 'a_venir' => 1, 'termine' => 2, 'forfait' => 3][$a->statut],
            'reps' => fn (Athlete $a) => $a->passages->sortByDesc('id')->first()?->repetitions,
            default => $position,
        };
        $sign = $direction === 'desc' ? -1 : 1;

        return $athletes
            ->sortBy([
                function (Athlete $a, Athlete $b) use ($key, $sign) {
                    [$ka, $kb] = [$key($a), $key($b)];

                    if ($ka === null || $kb === null) {
                        return ($ka === null) <=> ($kb === null);
                    }

                    return $sign * ($ka <=> $kb);
                },
                fn (Athlete $a, Athlete $b) => $position($a) <=> $position($b),
            ])
            ->values();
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

        // TV and loaders' screens show the athlete's bar and bench settings.
        if ($athlete->competition->isEnCours()) {
            rescue(fn () => CompetitionUpdated::dispatch($athlete->competition));
        }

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
        $detected = $this->categoryService->tryDetectCategory(
            isset($data['poids']) ? (float) $data['poids'] : null,
            $data['sexe'],
            Carbon::parse($data['date_naissance']),
            $competition
        );

        foreach (['weight', 'age'] as $dimension) {
            $chosen = ($data["{$dimension}_category_id"] ?? null) ?: null;
            $detectedId = $detected["{$dimension}_category"]?->id;

            $data["{$dimension}_category_id"] = $chosen ?? $detectedId;
            // A choice different from the detection is a manual correction:
            // recalculating the categories will leave it alone.
            $data["{$dimension}_category_manual"] = $chosen !== null && (int) $chosen !== $detectedId;
        }

        // Without bodyweight, a weight category is only provisional (declared
        // at registration): the weigh-in replaces it with the real one.
        if (! isset($data['poids'])) {
            $data['weight_category_manual'] = false;
        }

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

        // IPF, after a decided attempt: stays ranked with what they achieved.
        if ($athlete->attempts()->whereIn('statut', ['valide', 'refuse'])->exists()) {
            return back()->with('success', 'Abandon enregistré : ses essais restants sont retirés, ses essais réussis restent au classement.');
        }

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
            'poids' => ['nullable', 'numeric', 'min:0'],
            'sexe' => ['required', 'in:M,F'],
            'date_naissance' => ['required', 'date'],
        ]);

        $competition = $this->currentCompetitionService->getOrFail();

        $result = $this->categoryService->tryDetectCategory(
            $request->filled('poids') ? (float) $request->input('poids') : null,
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
