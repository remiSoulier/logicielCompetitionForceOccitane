<?php

namespace App\Services;

use App\Exceptions\DomainActionException;
use App\Models\Attempt;
use App\Models\Competition;
use App\Models\Platform;
use App\Models\RefereeDecision;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Referees on tablets: one device per position, a white or red light per
 * attempt (with the IPF cards for a red light), and the decision once every
 * referee has voted:
 *
 * - 3 referees: good lift with at least 2 white lights;
 * - 2 referees: good lift with at least 1 white light (a split is a good
 *   lift: the doubt benefits the lifter);
 * - 1 referee: their light.
 *
 * The lights stay hidden until every vote is in, then appear together.
 */
class RefereeService
{
    /** A position stays taken while its device checks in at least this often. */
    public const POST_TTL_SECONDS = 90;

    public const POST_LABELS = [
        'gauche' => 'Arbitre de gauche',
        'centre' => 'Arbitre central',
        'droit' => 'Arbitre de droite',
    ];

    /**
     * IPF cards by lift: why the light is red (IPF Technical Rulebook
     * effective 1 March 2026, « Failure cards / Paddles », pp. 10-12).
     * Red = failure 1, blue = failure 2, yellow = failure 3.
     */
    public const CARDS = [
        'squat' => [
            'rouge' => 'Profondeur insuffisante',
            'bleu' => 'Genoux non verrouillés (début, fin) / redescente pendant la montée',
            'jaune' => 'Autre (pieds, signaux, pareurs, coudes sur les cuisses, barre lâchée…)',
        ],
        'bench' => [
            'rouge' => 'Barre non amenée à la poitrine, ceinture touchée, coudes pas au niveau des épaules',
            'bleu' => 'Bras non verrouillés (avant « Start », à la fin) / redescente pendant la poussée',
            'jaune' => 'Autre (barre enfoncée ou soulevée, tête, épaules, fesses, pieds, signaux…)',
        ],
        'deadlift' => [
            'rouge' => 'Genoux non verrouillés / pas debout, épaules en arrière',
            'bleu' => 'Redescente avant la fin / barre soutenue sur les cuisses',
            'jaune' => 'Autre (descente avant le signal, barre lâchée, pieds…)',
        ],
    ];

    public function __construct(private AttemptService $attemptService) {}

    /**
     * Take a position for this device. Refused while another device holds
     * it, unless « force » (a tablet that died).
     */
    public function claim(Competition $competition, string $post, string $device, bool $force = false, ?Platform $platform = null): void
    {
        $this->assertPost($competition, $post);
        $holder = Cache::get($this->postKey($competition, $post, $platform));

        if ($holder !== null && $holder !== $device && ! $force) {
            throw new DomainActionException('Ce poste est déjà pris par un autre appareil.');
        }

        Cache::put($this->postKey($competition, $post, $platform), $device, self::POST_TTL_SECONDS);
    }

    /** The device still holds its position (refreshed at each check-in). */
    public function holds(Competition $competition, string $post, string $device, ?Platform $platform = null): bool
    {
        if (Cache::get($this->postKey($competition, $post, $platform)) !== $device) {
            return false;
        }

        Cache::put($this->postKey($competition, $post, $platform), $device, self::POST_TTL_SECONDS);

        return true;
    }

    /** Positions currently held by a device. */
    public function takenPosts(Competition $competition, ?Platform $platform = null): array
    {
        return array_values(array_filter($competition->refereePosts(), fn (string $post) => Cache::has($this->postKey($competition, $post, $platform))));
    }

    /**
     * Light of one referee on the attempt on the platform. It can change
     * until every referee has voted; then the decision is taken.
     */
    public function vote(Competition $competition, string $post, bool $white, array $cards = [], ?Platform $platform = null): Attempt
    {
        $this->assertPost($competition, $post);

        $cards = array_values(array_unique($cards));
        if (array_diff($cards, ['rouge', 'bleu', 'jaune'])) {
            throw new DomainActionException('Carton inconnu.');
        }
        if (! $white && $cards === []) {
            throw new DomainActionException('Choisissez au moins un carton pour une lampe rouge.');
        }

        return DB::transaction(function () use ($competition, $post, $white, $cards, $platform) {
            $competition = Competition::query()->whereKey($competition->id)->lockForUpdate()->firstOrFail();
            // The attempt on this platform (the first one by default).
            $current = ($platform ? Platform::find($platform->id) : $competition->platform())->essai_en_cours_id;
            $attempt = $current ? Attempt::query()->whereKey($current)->lockForUpdate()->first() : null;

            if (! $attempt || $attempt->statut !== 'en_cours') {
                throw new DomainActionException("Aucun essai n'est en cours.");
            }

            RefereeDecision::updateOrCreate(
                ['essai_id' => $attempt->id, 'poste' => $post],
                ['blanche' => $white, 'cartons' => $white ? null : $cards],
            );

            $decisions = $attempt->decisions()->whereIn('poste', $competition->refereePosts())->get();
            if ($decisions->count() === count($competition->refereePosts())) {
                $this->attemptService->decide($attempt, $this->isGoodLift($decisions->where('blanche', true)->count(), $decisions->count()), 'arbitres');
            }

            return $attempt->fresh();
        });
    }

    public function isGoodLift(int $whites, int $referees): bool
    {
        return match ($referees) {
            1 => $whites === 1,
            2 => $whites >= 1,
            default => $whites >= 2,
        };
    }

    /**
     * Lights of an attempt in position order, once revealed (all votes in
     * or decision taken); null before.
     */
    public function lights(Attempt $attempt, Competition $competition): ?array
    {
        $decisions = $attempt->relationLoaded('decisions') ? $attempt->decisions : $attempt->decisions()->get();

        if ($attempt->statut === 'en_cours' || $decisions->isEmpty()) {
            return null;
        }

        return collect($competition->refereePosts())
            ->map(function (string $post) use ($decisions) {
                $decision = $decisions->firstWhere('poste', $post);

                return [
                    'poste' => $post,
                    'blanche' => $decision?->blanche,
                    'cartons' => $decision?->cartons ?? [],
                ];
            })
            ->all();
    }

    private function assertPost(Competition $competition, string $post): void
    {
        if (! in_array($post, $competition->refereePosts(), true)) {
            throw new DomainActionException('Poste d\'arbitre inconnu pour cette compétition.');
        }
    }

    /** One set of positions per platform (the first one by default). */
    private function postKey(Competition $competition, string $post, ?Platform $platform = null): string
    {
        $platformId = $platform?->id ?? $competition->platform()->id;

        return "arbitre-poste:{$competition->id}:{$platformId}:{$post}";
    }
}
