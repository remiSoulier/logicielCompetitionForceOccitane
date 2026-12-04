<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Athlete;
use App\Models\Competition;
use App\Models\PassageGroup;
use App\Models\PassageGroupCategory;
use App\Services\CurrentCompetitionService;
use App\Services\PassageOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Passage order, organised in groups (flights). A ranking category
 * (bar × weight × age) is assigned to a group; an athlete can also be
 * assigned individually, which wins over their category's group.
 */
class OrdrePassageController extends Controller
{
    public function __construct(
        private CurrentCompetitionService $currentCompetitionService,
        private PassageOrderService $passageOrderService,
    ) {}

    /**
     * Sortable columns of the "categories without a group" table, with
     * their default direction.
     */
    private const CATEGORY_SORTS = [
        'age' => 'asc',
        'sexe' => 'asc',
        'poids' => 'asc',
        'barre' => 'asc',
        'athletes' => 'desc',
    ];

    public function index(Request $request): View
    {
        $competition = $this->currentCompetitionService->getOrFail();
        $plan = $this->passageOrderService->plan($competition);

        $sort = array_key_exists($request->input('cat_sort'), self::CATEGORY_SORTS) ? $request->input('cat_sort') : 'barre';
        $direction = in_array($request->input('cat_dir'), ['asc', 'desc'], true) ? $request->input('cat_dir') : self::CATEGORY_SORTS[$sort];

        return view('admin.ordre-passage.index', [
            'competition' => $competition,
            'plan' => $plan,
            'groups' => $plan->pluck('group')->filter()->values(),
            'unassignedCategories' => $this->unassignedCategories($competition, $sort, $direction),
            'categorySort' => $sort,
            'categoryDirection' => $direction,
            'categorySorts' => self::CATEGORY_SORTS,
            'platforms' => $competition->plateaux()->withCount('passageGroups')->get(),
        ]);
    }

    public function storeGroup(Request $request): RedirectResponse
    {
        $competition = $this->currentCompetitionService->getOrFail();
        $data = $request->validate(['nom' => ['required', 'string', 'max:255']]);

        $competition->passageGroups()->create($data + [
            'ordre' => $competition->passageGroups()->max('ordre') + 1,
        ]);

        return back()->with('success', "Groupe « {$data['nom']} » créé.");
    }

    public function updateGroup(Request $request, PassageGroup $group): RedirectResponse
    {
        $this->ensureCurrent($group->competition_id);
        $group->update($request->validate(['nom' => ['required', 'string', 'max:255']]));

        return back()->with('success', 'Groupe renommé.');
    }

    /**
     * « Classement à part » (Prime Time): the group gets its own general
     * ranking, all categories mixed.
     */
    public function toggleSeparateRanking(PassageGroup $group): RedirectResponse
    {
        $this->ensureCurrent($group->competition_id);
        $group->update(['classement_separe' => ! $group->classement_separe]);

        return back()->with('success', $group->classement_separe
            ? "« {$group->nom} » a désormais son propre classement général, toutes catégories confondues."
            : "« {$group->nom} » rejoint les classements généraux femmes et hommes.");
    }

    public function destroyGroup(PassageGroup $group): RedirectResponse
    {
        $this->ensureCurrent($group->competition_id);
        $group->delete();

        return back()->with('success', "Groupe « {$group->nom} » supprimé : ses athlètes sont de nouveau sans groupe.");
    }

    public function moveGroup(Request $request, PassageGroup $group, string $direction): RedirectResponse|JsonResponse
    {
        $this->ensureCurrent($group->competition_id);

        DB::transaction(function () use ($group, $direction) {
            $groups = PassageGroup::where('competition_id', $group->competition_id)
                ->orderBy('ordre')->orderBy('id')->lockForUpdate()->get()->values();
            $index = $groups->search(fn ($g) => $g->id === $group->id);
            $swap = $direction === 'up' ? $index - 1 : $index + 1;

            if ($swap < 0 || $swap >= $groups->count()) {
                return;
            }

            [$groups[$index], $groups[$swap]] = [$groups[$swap], $groups[$index]];
            $groups->each(fn (PassageGroup $g, int $i) => $g->update(['ordre' => $i + 1]));
        });

        return $request->expectsJson() ? response()->json(['success' => true]) : back();
    }

    /**
     * Assign several ranking categories at once, from the "categories
     * without a group" table. Rows left on "Choisir…" are ignored.
     */
    public function assignCategories(Request $request): RedirectResponse
    {
        $competition = $this->currentCompetitionService->getOrFail();
        $exists = fn (string $table) => Rule::exists($table, 'id')->where('competition_id', $competition->id);

        $request->validate([
            'assignments' => ['required', 'array'],
            'assignments.*.passage_group_id' => ['nullable', 'integer', $exists('passage_groups')],
            // No bar in IPF: weight × age categories.
            'assignments.*.bar_id' => [$competition->usesBars() ? 'required' : 'nullable', 'integer', $exists('bars')],
            'assignments.*.weight_category_id' => ['required', 'integer', $exists('weight_categories')],
            'assignments.*.age_category_id' => ['required', 'integer', $exists('age_categories')],
        ]);

        $assignments = collect($request->input('assignments'))->filter(fn (array $row) => ! empty($row['passage_group_id']));

        if ($assignments->isEmpty()) {
            return back()->with('error', 'Choisissez un groupe pour au moins une catégorie.');
        }

        DB::transaction(function () use ($assignments) {
            foreach ($assignments as $row) {
                PassageGroupCategory::updateOrCreate(
                    Arr::only($row, ['bar_id', 'weight_category_id', 'age_category_id']),
                    ['passage_group_id' => $row['passage_group_id']],
                );
            }
        });

        return back()->with('success', "{$assignments->count()} catégorie(s) affectée(s).");
    }

    public function unassignCategory(PassageGroupCategory $groupCategory): RedirectResponse
    {
        $this->ensureCurrent($groupCategory->group->competition_id);
        $groupCategory->delete();

        return back()->with('success', 'Catégorie retirée du groupe.');
    }

    /**
     * Assign an athlete individually ("prime time"), or put them back in
     * their category's group (empty value).
     */
    public function assignAthlete(Request $request, Athlete $athlete): RedirectResponse
    {
        $this->ensureCurrent($athlete->competition_id);
        $data = $request->validate([
            'passage_group_id' => [
                'nullable', 'integer',
                Rule::exists('passage_groups', 'id')->where('competition_id', $athlete->competition_id),
            ],
        ]);

        $groupId = $data['passage_group_id'] ?? null;

        // Choosing the group their category already goes to is not an
        // individual assignment: keep following the category.
        if ($groupId !== null && (int) $groupId === $this->categoryGroupId($athlete)) {
            $groupId = null;
        }

        $athlete->update(['passage_group_id' => $groupId]);

        return back()->with('success', "{$athlete->nomComplet()} : groupe mis à jour.");
    }

    /**
     * Manual order inside a group, from drag & drop. The bar still comes
     * first: this order only decides between athletes on the same bar.
     */
    public function reorder(Request $request): JsonResponse
    {
        $competition = $this->currentCompetitionService->getOrFail();
        $request->validate([
            'athlete_ids' => ['required', 'array'],
            'athlete_ids.*' => ['integer', Rule::exists('athletes', 'id')->where('competition_id', $competition->id)],
        ]);

        DB::transaction(function () use ($request) {
            foreach ($request->input('athlete_ids') as $index => $athleteId) {
                Athlete::whereKey($athleteId)->update(['ordre_passage' => $index + 1]);
            }
        });

        return response()->json(['success' => true]);
    }

    public function up(Request $request, Athlete $athlete): RedirectResponse|JsonResponse
    {
        return $this->respond($request, $this->swapWithNeighbor($athlete, -1));
    }

    public function down(Request $request, Athlete $athlete): RedirectResponse|JsonResponse
    {
        return $this->respond($request, $this->swapWithNeighbor($athlete, +1));
    }

    /**
     * JSON for the background requests of the passage-order screen,
     * a redirect otherwise.
     */
    private function respond(Request $request, ?string $error): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return $error
                ? response()->json(['message' => $error], 422)
                : response()->json(['success' => true]);
        }

        return $error ? back()->with('error', $error) : back();
    }

    /**
     * Swap with the previous / next athlete of the same group on the same
     * bar. The group is renumbered first so that swapping always works.
     * Returns an error message, or null when done.
     */
    private function swapWithNeighbor(Athlete $athlete, int $step): ?string
    {
        $this->ensureCurrent($athlete->competition_id);

        $entry = $this->passageOrderService->plan($athlete->competition)
            ->first(fn (array $entry) => $entry['athletes']->contains('id', $athlete->id));

        if (! $entry) {
            return "Cet athlète ne fait pas partie de l'ordre de passage (forfait ?).";
        }

        $athletes = $entry['athletes'];
        $index = $athletes->search(fn (Athlete $a) => $a->id === $athlete->id);
        $neighbor = $athletes->get($index + $step);

        // Already first / last of the group: nothing to do.
        if (! $neighbor) {
            return null;
        }

        if ($neighbor->bar_id !== $athlete->bar_id) {
            return "L'ordre suit la barre : seul un athlète sur la même barre peut être échangé.";
        }

        DB::transaction(function () use ($athletes, $index, $step) {
            $ordered = $athletes->values()->all();
            [$ordered[$index], $ordered[$index + $step]] = [$ordered[$index + $step], $ordered[$index]];

            foreach ($ordered as $position => $a) {
                Athlete::whereKey($a->id)->update(['ordre_passage' => $position + 1]);
            }
        });

        return null;
    }

    /**
     * Ranking categories that have athletes but no group yet, with their
     * athlete count, for the "assign to a group" list.
     */
    private function unassignedCategories(Competition $competition, string $sort, string $direction): Collection
    {
        $assigned = PassageGroupCategory::whereHas('group', fn ($q) => $q->where('competition_id', $competition->id))
            ->get()
            ->map->key();

        return $competition->athletes()
            ->with(['weightCategory', 'ageCategory', 'bar'])
            ->where('statut', '!=', 'forfait')
            ->get()
            ->filter(fn (Athlete $athlete) => $athlete->categoryKey() !== null && ! $assigned->contains($athlete->categoryKey()))
            ->groupBy(fn (Athlete $athlete) => $athlete->categoryKey())
            ->map(function (Collection $athletes) {
                $first = $athletes->first();

                return [
                    'bar' => $first->bar,
                    'weight_category' => $first->weightCategory,
                    'age_category' => $first->ageCategory,
                    'sexe' => $first->weightCategory->sexe,
                    'label' => $first->bar ? "{$first->categoryLabel()} · {$first->bar->chargeFormatted()} kg" : $first->categoryLabel(),
                    'count' => $athletes->count(),
                    // Default order: sex, bar, weight, age.
                    'sort' => [$first->weightCategory->sexe === 'F' ? 0 : 1, (float) ($first->bar?->charge ?? 0), ...$first->weightCategory->sortKey(), $first->ageCategory->ordre],
                ];
            })
            ->pipe(function (Collection $categories) use ($sort, $direction) {
                $key = match ($sort) {
                    'age' => fn (array $c) => $c['age_category']->ordre,
                    'sexe' => fn (array $c) => $c['sexe'] === 'F' ? 0 : 1,
                    'poids' => fn (array $c) => $c['weight_category']->sortKey(),
                    'athletes' => fn (array $c) => $c['count'],
                    default => fn (array $c) => [$c['sexe'] === 'F' ? 0 : 1, (float) ($c['bar']?->charge ?? 0)],
                };
                $sign = $direction === 'desc' ? -1 : 1;

                return $categories->sortBy([
                    fn (array $a, array $b) => $sign * ($key($a) <=> $key($b)),
                    fn (array $a, array $b) => $a['sort'] <=> $b['sort'],
                ]);
            })
            ->values();
    }

    private function categoryGroupId(Athlete $athlete): ?int
    {
        if (! $athlete->categoryKey()) {
            return null;
        }

        return PassageGroupCategory::where([
            'bar_id' => $athlete->bar_id,
            'weight_category_id' => $athlete->weight_category_id,
            'age_category_id' => $athlete->age_category_id,
        ])->value('passage_group_id');
    }

    /**
     * Groups and athletes are edited through the current competition only.
     */
    private function ensureCurrent(int $competitionId): void
    {
        abort_unless($competitionId === $this->currentCompetitionService->getOrFail()->id, 404);
    }
}
