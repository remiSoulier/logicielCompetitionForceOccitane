<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\DomainActionException;
use App\Http\Controllers\Controller;
use App\Models\AccessCode;
use App\Services\AccessCodeService;
use App\Services\CurrentCompetitionService;
use App\Services\QrCodeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * « Accès » : single-use codes for the régie tablets and the referees'
 * phones, the devices connected with them, and their disconnection.
 */
class AccesController extends Controller
{
    public function __construct(
        private CurrentCompetitionService $currentCompetitionService,
        private AccessCodeService $accessCodeService,
        private QrCodeService $qrCodeService,
    ) {}

    public function index(Request $request): View
    {
        $competition = $this->currentCompetitionService->getOrFail();
        $base = $this->qrCodeService->networkBase($request);
        // Régie first, then the referees from left to right.
        $order = ['gauche' => 1, 'centre' => 2, 'droit' => 3];
        $codes = AccessCode::with('platform')->where('competition_id', $competition->id)->whereNull('revoque_le')->get()
            ->sortBy(fn (AccessCode $code) => [$code->platform?->ordre ?? 1, array_search($code->role, [...AccessCode::STAFF_ROLES, AccessCode::ROLE_ARBITRE], true), $order[$code->poste] ?? 0, $code->id]);

        return view('admin.acces.index', [
            'competition' => $competition,
            'base' => $base,
            'waiting' => $codes->whereNull('utilise_le')->values()->map(fn (AccessCode $code) => [
                'code' => $code,
                'url' => $base ? $base.'/acces/'.$code->code : null,
                'qr' => $base ? $this->qrCodeService->svg($base.'/acces/'.$code->code, 160) : null,
            ]),
            'connected' => $codes->whereNotNull('utilise_le')->values(),
            // Several platforms: each code opens one.
            'platforms' => ($platforms = $competition->plateaux()->get())->count() > 1 ? $platforms : collect(),
            'posts' => $competition->isIpf() ? $competition->refereePosts() : [],
        ]);
    }

    /** New codes: « regie » (several at once) or one referee position. */
    public function store(Request $request): RedirectResponse
    {
        $competition = $this->currentCompetitionService->getOrFail();
        $data = $request->validate([
            'role' => ['required', Rule::in(['regie', 'feuille', 'passage', 'jury', 'arbitre', 'arbitres'])],
            'poste' => ['nullable', 'string'],
            'nombre' => ['nullable', 'integer', 'min:1', 'max:10'],
            'plateau_id' => ['nullable', 'integer'],
        ]);
        $platform = isset($data['plateau_id']) ? $competition->plateaux()->whereKey($data['plateau_id'])->first() : null;
        if (isset($data['plateau_id']) && ! $platform) {
            return back()->with('error', 'Plateau inconnu pour cette compétition.');
        }

        try {
            $made = match ($data['role']) {
                'regie', 'feuille', 'passage', 'jury' => collect(range(1, $data['nombre'] ?? 1))->map(fn () => $this->accessCodeService->generate($competition, $data['role'], null, $request->user(), $platform)),
                'arbitre' => collect([$this->accessCodeService->generate($competition, AccessCode::ROLE_ARBITRE, $data['poste'] ?? null, $request->user(), $platform)]),
                // One code per referee position of the competition.
                'arbitres' => collect($competition->refereePosts())->map(fn (string $post) => $this->accessCodeService->generate($competition, AccessCode::ROLE_ARBITRE, $post, $request->user(), $platform)),
            };
        } catch (DomainActionException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', $made->count() > 1 ? "{$made->count()} codes créés." : 'Code créé.');
    }

    /** « Déconnecter » : the device (or the unused code) stops working at once. */
    public function revoke(AccessCode $code): RedirectResponse
    {
        $this->ensureCurrent($code);
        $this->accessCodeService->revoke($code);

        return back()->with('success', "Code {$code->formatted()} désactivé".($code->isUsed() ? ' : l\'appareil est déconnecté.' : '.'));
    }

    /** « Remplacer » : the old code stops, a new one for the same role. */
    public function replace(Request $request, AccessCode $code): RedirectResponse
    {
        $this->ensureCurrent($code);
        $new = $this->accessCodeService->replace($code, $request->user());

        return back()->with('success', "Nouveau code {$new->formatted()} ({$new->label()}) : l'ancien ne marche plus.");
    }

    private function ensureCurrent(AccessCode $code): void
    {
        abort_unless($code->competition_id === $this->currentCompetitionService->getOrFail()->id, 404);
    }
}
