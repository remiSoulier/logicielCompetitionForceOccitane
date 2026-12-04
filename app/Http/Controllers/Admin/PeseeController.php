<?php

namespace App\Http\Controllers\Admin;

use App\Events\CompetitionUpdated;
use App\Events\RankingUpdated;
use App\Exceptions\DomainActionException;
use App\Http\Controllers\Controller;
use App\Models\Athlete;
use App\Services\CategoryService;
use App\Services\CurrentCompetitionService;
use App\Services\PassageOrderService;
use App\Services\WeighInService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Weigh-in: one row per athlete, in passage order, to record the bodyweight
 * and, for the squat and the bench press, the rack and safety heights. In
 * IPF, also the lot number and the first attempt of each lift.
 * Each row is saved on its own, without reloading the page.
 */
class PeseeController extends Controller
{
    public function __construct(
        private CurrentCompetitionService $currentCompetitionService,
        private PassageOrderService $passageOrderService,
        private CategoryService $categoryService,
        private WeighInService $weighInService,
    ) {}

    /** Weigh-in: bodyweight, lot, openers, « hors match ». */
    public function index(): View
    {
        return $this->page('pesee');
    }

    /** Rack settings (squat, bench press), apart from the weigh-in. */
    public function racks(): View|RedirectResponse
    {
        if (! Athlete::rackFields($this->currentCompetitionService->getOrFail())) {
            return redirect()->route('admin.pesee.index')->with('error', 'Pas de rack pour ce mouvement.');
        }

        return $this->page('racks');
    }

    private function page(string $mode): View
    {
        $competition = $this->currentCompetitionService->getOrFail();
        $plan = $this->passageOrderService->plan($competition)->filter(fn (array $entry) => $entry['athletes']->isNotEmpty())->values();
        $athletes = $plan->flatMap(fn (array $entry) => $entry['athletes'])
            ->each(fn (Athlete $athlete) => $athlete->setRelation('competition', $competition));
        (new EloquentCollection($athletes->all()))->load('attempts');

        return view('admin.pesee.index', [
            'competition' => $competition,
            'mode' => $mode,
            'plan' => $plan,
            'rackFields' => $mode === 'racks' ? Athlete::rackFields($competition) : [],
            'lifts' => $mode === 'pesee' && $competition->isIpf() ? $competition->lifts() : [],
            'total' => $athletes->count(),
            'done' => $athletes->filter(fn (Athlete $athlete) => $mode === 'racks' ? $athlete->hasRackSettings() : $athlete->isWeighedIn())->count(),
        ]);
    }

    public function update(Request $request, Athlete $athlete): JsonResponse
    {
        $competition = $athlete->competition;
        $rules = [
            'poids' => ['nullable', 'numeric', 'min:0'],
            'hauteur_rack' => ['nullable', 'string', 'max:10'],
            'hauteur_securites' => ['nullable', 'string', 'max:10'],
            // « Hors match » (nationality, weigh-in…): lifts, not ranked.
            'hors_match' => ['sometimes', 'boolean'],
            'hors_match_motif' => ['nullable', Rule::in(array_keys(Athlete::OUT_OF_COMPETITION_REASONS))],
        ];

        if ($competition->isIpf()) {
            $rules += [
                'numero_tirage' => [
                    'nullable', 'integer', 'min:1', 'max:999',
                    Rule::unique('athletes', 'numero_tirage')->where('competition_id', $competition->id)->ignore($athlete->id),
                ],
                'hauteur_rack_squat' => ['nullable', 'string', 'max:10'],
            ];
            foreach ($competition->lifts() as $lift) {
                $rules["premiere_{$lift}"] = ['nullable', 'numeric'];
            }
        }

        $data = $request->validate($rules, ['numero_tirage.unique' => 'Ce numéro de tirage est déjà pris.']);
        $openers = collect($data)->filter(fn ($value, string $key) => str_starts_with($key, 'premiere_'));
        $athlete->fill(collect($data)->except($openers->keys())->all());
        if (! $athlete->hors_match) {
            $athlete->hors_match_motif = null;
        }

        // The bodyweight measured at the weigh-in can change the weight
        // category, unless the admin chose it by hand.
        if ($athlete->isDirty('poids') && ! $athlete->weight_category_manual) {
            $athlete->weight_category_id = $this->categoryService->detectFor($athlete)['weight_category']?->id;
        }

        try {
            DB::transaction(function () use ($athlete, $openers) {
                $athlete->save();

                foreach ($openers as $key => $charge) {
                    $this->weighInService->setOpener($athlete, substr($key, strlen('premiere_')), $charge === null ? null : (float) $charge);
                }
            });
        } catch (DomainActionException $exception) {
            throw ValidationException::withMessages(['premiere' => $exception->getMessage()]);
        }

        $athlete->load('weightCategory', 'attempts');

        // The loaders' screen shows these settings: refresh it.
        if ($competition->isEnCours()) {
            rescue(fn () => CompetitionUpdated::dispatch($competition));
            rescue(fn () => RankingUpdated::dispatch($competition->id));
        }

        return response()->json([
            ...$athlete->only(['poids', 'numero_tirage', 'hauteur_rack', 'hauteur_securites', 'hauteur_rack_squat', 'hors_match', 'hors_match_motif']),
            'premieres' => $competition->isIpf() ? $athlete->openers() : [],
            'weight_category' => $athlete->weightCategory?->displayName(),
            'complete' => $athlete->isWeighedIn(),
            'racks_complete' => $athlete->hasRackSettings(),
        ]);
    }

    /** IPF: lot numbers drawn at random for the athletes who have none. */
    public function drawLots(): RedirectResponse
    {
        $competition = $this->currentCompetitionService->getOrFail();

        if (! $competition->isIpf()) {
            return back()->with('error', 'Le tirage au sort concerne les compétitions IPF.');
        }

        $count = $this->weighInService->drawLots($competition);

        return back()->with('success', $count === 0
            ? 'Tous les athlètes ont déjà un numéro de tirage.'
            : "Numéro de tirage donné à {$count} athlète".($count > 1 ? 's' : '').'.');
    }
}
