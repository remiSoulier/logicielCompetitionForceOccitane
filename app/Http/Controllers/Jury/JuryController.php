<?php

namespace App\Http\Controllers\Jury;

use App\Events\CompetitionUpdated;
use App\Exceptions\DomainActionException;
use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Models\Competition;
use App\Models\JuryCorrection;
use App\Models\Platform;
use App\Models\Reattempt;
use App\Services\AccessCodeService;
use App\Services\AttemptService;
use App\Services\CurrentCompetitionService;
use App\Services\CurrentPlatformService;
use App\Services\IpfStateService;
use App\Services\PassageOrderService;
use App\Services\RefereeService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The jury of an IPF competition: every attempt with the referees' lights
 * and cards, live; correct a decision; grant an attempt to redo (loading,
 * spotter, equipment, announcement or refereeing error); the history of
 * its decisions. An organiser account or a « Jury » access code.
 */
class JuryController extends Controller
{
    /** Decided attempts shown, newest first. */
    private const ATTEMPTS_SHOWN = 40;

    public function __construct(
        private AttemptService $attemptService,
        private IpfStateService $ipfStateService,
        private RefereeService $refereeService,
        private CurrentCompetitionService $currentCompetitionService,
        private AccessCodeService $accessCodeService,
    ) {}

    public function index(): View|RedirectResponse
    {
        $competition = $this->currentCompetitionService->getOrFail();
        if (! $competition->isIpf()) {
            return redirect()->route('regie.index');
        }

        return view('jury.index', [
            'competition' => $competition,
            'platform' => app(CurrentPlatformService::class)->get($competition),
            'platformChoices' => app(CurrentPlatformService::class)->choices($competition),
        ]);
    }

    public function state(): JsonResponse
    {
        $competition = $this->competition();

        return response()->json($this->build($competition, app(CurrentPlatformService::class)->get($competition)));
    }

    public function correct(Request $request, Attempt $attempt): JsonResponse
    {
        $data = $request->validate(['valide' => ['required', 'boolean']]);

        return $this->act($request, $attempt, function () use ($request, $attempt, $data) {
            $before = $attempt->statut;
            $after = $this->attemptService->correct($attempt, (bool) $data['valide'])->statut;
            if ($after !== $before) {
                JuryCorrection::create(['essai_id' => $attempt->id, 'ancien_statut' => $before, 'nouveau_statut' => $after] + $this->author($request));
            }
        });
    }

    public function reattempt(Request $request, Attempt $attempt): JsonResponse
    {
        $data = $request->validate([
            'motif' => ['required', Rule::in(array_keys(Reattempt::REASONS))],
            'charge' => ['nullable', 'numeric', 'min:0', 'max:1500'],
            'placement' => ['nullable', Rule::in(array_keys(Reattempt::PLACEMENTS))],
        ]);

        return $this->act($request, $attempt, function () use ($request, $attempt, $data) {
            $this->attemptService->grantReattempt(
                $attempt, $data['motif'], isset($data['charge']) ? (float) $data['charge'] : null, $data['placement'] ?? null, $request->user()?->id,
            );
            Reattempt::where('essai_id', $attempt->id)->latest('id')->first()?->update(['code_acces_id' => $this->author($request)['code_acces_id']]);
        });
    }

    /**
     * The attempt on the platform (who voted), the decided attempts with
     * their lights, and the jury's history.
     */
    public function build(Competition $competition, ?Platform $platform = null): array
    {
        // The jury of one platform (the first one by default).
        $platform ??= $competition->platform();
        $athleteIds = app(PassageOrderService::class)->plan($competition, $platform)->flatMap(fn (array $entry) => $entry['athletes']->pluck('id'));
        $currentId = $platform->essai_en_cours_id;
        $current = $currentId ? Attempt::with('athlete')->find($currentId) : null;
        $decided = Attempt::query()
            ->whereIn('statut', ['valide', 'refuse'])
            ->whereIn('athlete_id', $athleteIds)
            ->with(['athlete', 'decisions'])
            ->orderByDesc('decide_le')->orderByDesc('id')
            ->limit(self::ATTEMPTS_SHOWN)
            ->get();

        $corrections = JuryCorrection::with(['attempt.athlete', 'user'])
            ->whereHas('attempt', fn ($q) => $q->whereIn('athlete_id', $athleteIds))
            ->get()->map(fn (JuryCorrection $c) => [
                'quand' => $c->created_at, 'essai' => $c->attempt, 'par' => $c->user?->name ?? ($c->code_acces_id ? 'Code jury' : '—'),
                'texte' => 'Décision corrigée : '.($c->ancien_statut === 'valide' ? 'valide' : 'refusé').' → '.($c->nouveau_statut === 'valide' ? 'valide' : 'refusé'),
            ]);
        $reattempts = Reattempt::with(['attempt.athlete', 'user'])
            ->whereHas('attempt', fn ($q) => $q->whereIn('athlete_id', $athleteIds))
            ->get()->map(fn (Reattempt $r) => [
                'quand' => $r->created_at, 'essai' => $r->attempt, 'par' => $r->user?->name ?? ($r->code_acces_id ? 'Code jury' : '—'),
                'texte' => 'Essai à refaire ('.(Reattempt::REASONS[$r->motif] ?? $r->motif).') : '.($r->ancien_statut === 'valide' ? 'valide' : 'refusé')
                    .' annulé, '.rtrim(rtrim(number_format((float) $r->nouvelle_charge, 2, ',', ''), '0'), ',').' kg, '.mb_strtolower(Reattempt::PLACEMENTS[$r->placement] ?? ''),
            ]);

        return [
            'competition' => ['statut' => $competition->statut, 'nom' => $competition->nom],
            'plateau' => ['id' => $platform->id, 'nom' => $platform->nom],
            'serveurMaintenant' => now()->toIso8601ZuluString('millisecond'),
            'en_cours' => $current ? $this->ipfStateService->serializeAttempt($current, $competition) + [
                'votes' => array_values(array_intersect($competition->refereePosts(), $current->decisions()->pluck('poste')->all())),
            ] : null,
            'postes' => $competition->refereePosts(),
            'essais' => $decided->map(fn (Attempt $a) => $this->ipfStateService->serializeAttempt($a, $competition) + [
                'lumieres' => $this->refereeService->lights($a, $competition),
                'decide_par' => $a->decide_par,
                'decide_le' => $a->decide_le?->toIso8601ZuluString('millisecond'),
            ])->values()->all(),
            'historique' => $corrections->concat($reattempts)->sortByDesc('quand')->values()->map(fn (array $h) => [
                'quand' => $h['quand']?->toIso8601ZuluString('millisecond'),
                'athlete' => $h['essai']?->athlete?->nomComplet(),
                'essai' => $h['essai'] ? ['mouvement' => $h['essai']->mouvement, 'numero' => $h['essai']->numero] : null,
                'texte' => $h['texte'],
                'par' => $h['par'],
            ])->all(),
        ];
    }

    /** Who decided: the organiser's account, or the « Jury » code of the device. */
    private function author(Request $request): array
    {
        return ['user_id' => $request->user()?->id, 'code_acces_id' => $this->accessCodeService->current()?->id];
    }

    private function act(Request $request, Attempt $attempt, Closure $action): JsonResponse
    {
        $competition = $this->competition();
        abort_if($attempt->athlete->competition_id !== $competition->id, 404);
        // This jury's platform only.
        $platform = app(CurrentPlatformService::class)->get($competition);
        abort_unless(app(PassageOrderService::class)->platformFor($attempt->athlete)->id === $platform->id, 403, "Cet essai n'est pas sur ce plateau.");

        try {
            $action();
        } catch (DomainActionException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $competition->refresh();
        // Screens, régie and the other jury devices reload.
        rescue(fn () => CompetitionUpdated::dispatch($competition));

        return response()->json($this->build($competition, $platform->fresh()));
    }

    private function competition(): Competition
    {
        $competition = $this->currentCompetitionService->getOrFail();
        abort_unless($competition->isIpf(), 404);

        return $competition;
    }
}
