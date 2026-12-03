<?php

namespace App\Http\Controllers;

use App\Events\CompetitionUpdated;
use App\Exceptions\DomainActionException;
use App\Models\AccessCode;
use App\Models\Attempt;
use App\Models\Competition;
use App\Models\Platform;
use App\Services\AccessCodeService;
use App\Services\CurrentCompetitionService;
use App\Services\CurrentPlatformService;
use App\Services\PassageOrderService;
use App\Services\RefereeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Referee page on a tablet or phone, opened with a referee access code (no
 * account; the code fixes the position) or by a staff member logged in.
 */
class ArbitreController extends Controller
{
    public function __construct(
        private CurrentCompetitionService $currentCompetitionService,
        private RefereeService $refereeService,
        private AccessCodeService $accessCodeService,
    ) {}

    public function show(Request $request): View|Response
    {
        $competition = $this->currentCompetitionService->get();

        if (! $competition || ! $this->allowed($request, $competition)) {
            return response()->view('arbitre.refuse', [], 403);
        }

        return view('arbitre.show', [
            'competition' => $competition,
            'platform' => $this->platform($competition),
            // A referee code fixes the position.
            'postImpose' => $this->refereeCode()?->poste,
        ]);
    }

    public function state(Request $request): JsonResponse
    {
        $competition = $this->competition($request);
        $data = $request->validate(['poste' => ['nullable', 'string'], 'appareil' => ['required', 'string', 'max:64']]);
        $post = $data['poste'] ?? null;

        // The referee's platform: the code's, or the one chosen by the staff.
        $platform = $this->platform($competition);
        $currentId = $platform->essai_en_cours_id;
        $current = $currentId ? Attempt::with(['athlete', 'decisions'])->find($currentId) : null;
        $athleteIds = app(PassageOrderService::class)->plan($competition, $platform)->flatMap(fn (array $entry) => $entry['athletes']->pluck('id'));
        $last = Attempt::query()
            ->whereIn('statut', ['valide', 'refuse'])
            ->whereIn('athlete_id', $athleteIds)
            ->with(['athlete', 'decisions'])
            ->orderByDesc('decide_le')->orderByDesc('id')
            ->first();
        $taken = $this->refereeService->takenPosts($competition, $platform);
        $holds = $post !== null && $this->refereeService->holds($competition, $post, $data['appareil'], $platform);
        $myVote = $current && $post ? $current->decisions->firstWhere('poste', $post) : null;

        return response()->json([
            'competition' => ['nom' => $competition->nom, 'statut' => $competition->statut, 'ipf' => $competition->isIpf()],
            'plateau' => ['id' => $platform->id, 'nom' => $platform->nom, 'plusieurs' => $competition->plateaux()->count() > 1],
            'postes' => collect($competition->refereePosts())->map(fn (string $p) => [
                'poste' => $p,
                'libelle' => RefereeService::POST_LABELS[$p],
                'pris' => in_array($p, $taken, true) && ! ($p === $post && $holds),
            ])->all(),
            'poste_tenu' => $holds,
            'essai' => $current ? $this->attempt($current) : null,
            'mon_vote' => $myVote ? ['blanche' => $myVote->blanche, 'cartons' => $myVote->cartons ?? []] : null,
            'votes_recus' => $current ? $current->decisions->whereIn('poste', $competition->refereePosts())->count() : 0,
            'votes_attendus' => count($competition->refereePosts()),
            'cartons' => RefereeService::CARDS,
            'dernier' => $last ? $this->attempt($last) + [
                'lumieres' => $this->refereeService->lights($last, $competition),
                'decide_le' => $last->decide_le?->toIso8601ZuluString(),
            ] : null,
            'serveurMaintenant' => now()->toIso8601ZuluString('millisecond'),
        ]);
    }

    public function claim(Request $request): JsonResponse
    {
        $competition = $this->competition($request);
        $data = $request->validate([
            'poste' => ['required', Rule::in($competition->refereePosts())],
            'appareil' => ['required', 'string', 'max:64'],
            'forcer' => ['sometimes', 'boolean'],
        ]);

        $code = $this->refereeCode();
        if ($code && $code->poste !== $data['poste']) {
            return response()->json(['message' => 'Ce code d\'accès est celui d\'un autre poste.'], 403);
        }

        try {
            // The code of a position takes it over (the previous device is replaced).
            $this->refereeService->claim($competition, $data['poste'], $data['appareil'], $code !== null || (bool) ($data['forcer'] ?? false), $this->platform($competition));
        } catch (DomainActionException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        }

        rescue(fn () => CompetitionUpdated::dispatch($competition));

        return response()->json(['poste' => $data['poste']]);
    }

    public function vote(Request $request): JsonResponse
    {
        $competition = $this->competition($request);
        $data = $request->validate([
            'poste' => ['required', 'string'],
            'appareil' => ['required', 'string', 'max:64'],
            'blanche' => ['required', 'boolean'],
            'cartons' => ['array'],
            'cartons.*' => ['string'],
        ]);

        $platform = $this->platform($competition);
        if (! $this->refereeService->holds($competition, $data['poste'], $data['appareil'], $platform)) {
            return response()->json(['message' => 'Ce poste a été repris par un autre appareil : choisissez de nouveau votre poste.'], 409);
        }

        try {
            $this->refereeService->vote($competition, $data['poste'], (bool) $data['blanche'], $data['cartons'] ?? [], $platform);
        } catch (DomainActionException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        rescue(fn () => CompetitionUpdated::dispatch($competition->fresh()));

        return response()->json(['ok' => true]);
    }

    private function attempt(Attempt $attempt): array
    {
        return [
            'id' => $attempt->id,
            'statut' => $attempt->statut,
            'nom_complet' => $attempt->athlete->nomComplet(),
            'mouvement' => $attempt->mouvement,
            'mouvement_libelle' => Competition::LIFTS[$attempt->mouvement] ?? $attempt->mouvement,
            'numero' => $attempt->numero,
            'charge' => $attempt->charge !== null ? (float) $attempt->charge : null,
        ];
    }

    /** A staff member, or a device connected with a referee code of this competition. */
    private function allowed(Request $request, Competition $competition): bool
    {
        return $request->user() !== null || $this->refereeCode()?->competition_id === $competition->id;
    }

    private function platform(Competition $competition): Platform
    {
        return app(CurrentPlatformService::class)->get($competition);
    }

    private function refereeCode(): ?AccessCode
    {
        $code = $this->accessCodeService->current();

        return $code?->role === AccessCode::ROLE_ARBITRE ? $code : null;
    }

    private function competition(Request $request): Competition
    {
        $competition = $this->currentCompetitionService->get();
        abort_unless($competition && $this->allowed($request, $competition), 403, 'Accès arbitre requis : connectez-vous avec un code d\'accès arbitre.');
        abort_unless($competition->isIpf(), 404, "La compétition en cours n'est pas jugée par des arbitres.");

        return $competition;
    }
}
