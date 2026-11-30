<?php

namespace App\Http\Controllers\Admin;

use App\Events\CompetitionUpdated;
use App\Http\Controllers\Controller;
use App\Models\Athlete;
use App\Services\CategoryService;
use App\Services\CurrentCompetitionService;
use App\Services\PassageOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Weigh-in: one row per athlete, in passage order, to record the bodyweight
 * and, for the squat and the bench press, the rack and safety heights.
 * Each row is saved on its own, without reloading the page.
 */
class PeseeController extends Controller
{
    public function __construct(
        private CurrentCompetitionService $currentCompetitionService,
        private PassageOrderService $passageOrderService,
        private CategoryService $categoryService,
    ) {}

    public function index(): View
    {
        $competition = $this->currentCompetitionService->getOrFail();
        $plan = $this->passageOrderService->plan($competition)->filter(fn (array $entry) => $entry['athletes']->isNotEmpty())->values();
        $athletes = $plan->flatMap(fn (array $entry) => $entry['athletes'])
            ->each(fn (Athlete $athlete) => $athlete->setRelation('competition', $competition));

        return view('admin.pesee.index', [
            'competition' => $competition,
            'plan' => $plan,
            'total' => $athletes->count(),
            'done' => $athletes->filter(fn (Athlete $athlete) => $athlete->isWeighedIn())->count(),
        ]);
    }

    public function update(Request $request, Athlete $athlete): JsonResponse
    {
        $data = $request->validate([
            'poids' => ['nullable', 'numeric', 'min:0'],
            'hauteur_rack' => ['nullable', 'string', 'max:10'],
            'hauteur_securites' => ['nullable', 'string', 'max:10'],
        ]);

        $athlete->fill($data);

        // The bodyweight measured at the weigh-in can change the weight
        // category, unless the admin chose it by hand.
        if ($athlete->isDirty('poids') && ! $athlete->weight_category_manual) {
            $athlete->weight_category_id = $this->categoryService->detectFor($athlete)['weight_category']?->id;
        }

        $athlete->save();
        $athlete->load('weightCategory');

        // The loaders' screen shows these settings: refresh it.
        if ($athlete->competition->isEnCours()) {
            rescue(fn () => CompetitionUpdated::dispatch($athlete->competition));
        }

        return response()->json([
            'poids' => $athlete->poids,
            'hauteur_rack' => $athlete->hauteur_rack,
            'hauteur_securites' => $athlete->hauteur_securites,
            'weight_category' => $athlete->weightCategory?->displayName(),
            'complete' => $athlete->isWeighedIn(),
        ]);
    }
}
