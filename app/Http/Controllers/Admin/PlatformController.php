<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccessCode;
use App\Models\PassageGroup;
use App\Models\Platform;
use App\Services\AccessCodeService;
use App\Services\CurrentCompetitionService;
use App\Services\PassageOrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Platforms of the opened competition (page Ordre de passage): add, rename,
 * remove, and which platform each group lifts on. « Plateau 1 » always
 * stays; a platform or group in use cannot be removed or moved.
 */
class PlatformController extends Controller
{
    public function __construct(private CurrentCompetitionService $currentCompetitionService) {}

    public function store(Request $request): RedirectResponse
    {
        $competition = $this->currentCompetitionService->getOrFail();
        $number = (int) $competition->plateaux()->max('ordre') + 1;
        $data = $request->validate(['nom' => ['nullable', 'string', 'max:60']]);

        $platform = $competition->plateaux()->create(['nom' => ($data['nom'] ?? '') ?: "Plateau {$number}", 'ordre' => $number]);

        return back()->with('success', "« {$platform->nom} » ajouté : affectez-lui des groupes ; ses écrans sont dans Connecter un appareil.");
    }

    public function update(Request $request, Platform $platform): RedirectResponse
    {
        $this->ensureCurrent($platform);
        $platform->update($request->validate(['nom' => ['required', 'string', 'max:60']]));

        return back()->with('success', 'Plateau renommé.');
    }

    public function destroy(Platform $platform, AccessCodeService $accessCodeService): RedirectResponse
    {
        $this->ensureCurrent($platform);

        if ($platform->isFirst()) {
            return back()->with('error', 'Le premier plateau ne se supprime pas.');
        }
        if ($platform->athlete_en_cours_id !== null || $platform->essai_en_cours_id !== null) {
            return back()->with('error', "« {$platform->nom} » a un passage en cours : terminez-le avant de le supprimer.");
        }

        DB::transaction(function () use ($platform, $accessCodeService) {
            // Its groups go back to the first platform; its devices are disconnected.
            $platform->passageGroups()->update(['plateau_id' => null]);
            AccessCode::where('plateau_id', $platform->id)->whereNull('revoque_le')->get()->each(fn (AccessCode $code) => $accessCodeService->revoke($code));
            $platform->delete();
        });

        return back()->with('success', "« {$platform->nom} » supprimé : ses groupes passent sur le premier plateau, ses codes d'accès sont déconnectés.");
    }

    /** The platform a group lifts on. */
    public function assignGroup(Request $request, PassageGroup $group): RedirectResponse
    {
        $competition = $this->currentCompetitionService->getOrFail();
        abort_unless($group->competition_id === $competition->id, 404);
        $platform = $competition->plateaux()->whereKey($request->validate(['plateau_id' => ['required', 'integer']])['plateau_id'])->first();
        if (! $platform) {
            return back()->with('error', 'Plateau inconnu pour cette compétition.');
        }

        $busy = $competition->plateaux()->whereNotNull('athlete_en_cours_id')->pluck('athlete_en_cours_id');
        $inGroup = app(PassageOrderService::class)->plan($competition)
            ->first(fn (array $entry) => $entry['group']?->id === $group->id)['athletes'] ?? collect();
        if ($inGroup->pluck('id')->intersect($busy)->isNotEmpty()) {
            return back()->with('error', "Un athlète de « {$group->nom} » est sur le plateau : attendez la fin de son passage.");
        }

        $group->update(['plateau_id' => $platform->isFirst() ? null : $platform->id]);

        return back()->with('success', "« {$group->nom} » passe sur « {$platform->nom} ».");
    }

    private function ensureCurrent(Platform $platform): void
    {
        abort_unless($platform->competition_id === $this->currentCompetitionService->getOrFail()->id, 404);
    }
}
