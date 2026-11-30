<?php

namespace App\Http\Controllers;

use App\Events\CompetitionUpdated;
use App\Exceptions\DomainActionException;
use App\Models\Attempt;
use App\Models\Competition;
use App\Services\CurrentCompetitionService;
use App\Services\RefereeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Referee page on a tablet or phone, opened with the referees' QR code (no
 * account needed) or by a staff member already logged in.
 */
class ArbitreController extends Controller
{
    private const SESSION_KEY = 'arbitre_competition';

    public function __construct(
        private CurrentCompetitionService $currentCompetitionService,
        private RefereeService $refereeService,
    ) {}

    /** The QR code link: gives this device access to the referee page. */
    public function access(Request $request, string $token): RedirectResponse
    {
        $competition = Competition::where('jeton_arbitres', $token)->first();
        abort_unless($competition && hash_equals($competition->jeton_arbitres, $token), 403, 'Lien arbitres invalide : scannez le QR code de la page « Connecter un appareil ».');

        $request->session()->put(self::SESSION_KEY, $competition->id);

        return redirect()->route('arbitre');
    }

    public function show(Request $request): View|Response
    {
        $competition = $this->currentCompetitionService->get();

        if (! $competition || ! $this->allowed($request, $competition)) {
            return response()->view('arbitre.refuse', [], 403);
        }

        return view('arbitre.show', ['competition' => $competition]);
    }

    public function state(Request $request): JsonResponse
    {
        $competition = $this->competition($request);
        $data = $request->validate(['poste' => ['nullable', 'string'], 'appareil' => ['required', 'string', 'max:64']]);
        $post = $data['poste'] ?? null;

        $current = $competition->essai_en_cours_id ? Attempt::with(['athlete', 'decisions'])->find($competition->essai_en_cours_id) : null;
        $last = Attempt::query()
            ->whereIn('statut', ['valide', 'refuse'])
            ->whereHas('athlete', fn ($q) => $q->where('competition_id', $competition->id))
            ->with(['athlete', 'decisions'])
            ->orderByDesc('decide_le')->orderByDesc('id')
            ->first();
        $taken = $this->refereeService->takenPosts($competition);
        $holds = $post !== null && $this->refereeService->holds($competition, $post, $data['appareil']);
        $myVote = $current && $post ? $current->decisions->firstWhere('poste', $post) : null;

        return response()->json([
            'competition' => ['nom' => $competition->nom, 'statut' => $competition->statut, 'ipf' => $competition->isIpf()],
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

        try {
            $this->refereeService->claim($competition, $data['poste'], $data['appareil'], (bool) ($data['forcer'] ?? false));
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

        if (! $this->refereeService->holds($competition, $data['poste'], $data['appareil'])) {
            return response()->json(['message' => 'Ce poste a été repris par un autre appareil : choisissez de nouveau votre poste.'], 409);
        }

        try {
            $this->refereeService->vote($competition, $data['poste'], (bool) $data['blanche'], $data['cartons'] ?? []);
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

    private function allowed(Request $request, Competition $competition): bool
    {
        return $request->user() !== null || (int) $request->session()->get(self::SESSION_KEY) === $competition->id;
    }

    private function competition(Request $request): Competition
    {
        $competition = $this->currentCompetitionService->get();
        abort_unless($competition && $this->allowed($request, $competition), 403, 'Accès arbitre requis : scannez le QR code arbitres.');
        abort_unless($competition->isIpf(), 404, "La compétition en cours n'est pas jugée par des arbitres.");

        return $competition;
    }
}
