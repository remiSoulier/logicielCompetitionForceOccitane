<?php

namespace App\Services;

use App\Exceptions\DomainActionException;
use App\Models\Attempt;
use App\Models\Competition;
use App\Models\RefereeDecision;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Referees on tablets: one device per position, a white or red light per
 * attempt (with the IPF cards for a red light), and the decision once every
 * referee has voted:
 *
 * - 3 referees: good lift with at least 2 white lights;
 * - 2 referees: good lift with 2 white lights (a split is a no lift);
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
     * IPF cards by lift: why the light is red. To be checked against the
     * IPF technical rules in force.
     */
    public const CARDS = [
        'squat' => [
            'rouge' => 'Profondeur insuffisante',
            'bleu' => 'Pas de verrouillage / redescente de la barre',
            'jaune' => 'Autre (pieds, signaux, pareurs, coudes…)',
        ],
        'bench' => [
            'rouge' => 'Barre non amenée à la poitrine / enfoncée',
            'bleu' => 'Redescente de la barre / bras non verrouillés',
            'jaune' => 'Autre (fesses, pieds, tête, signaux…)',
        ],
        'deadlift' => [
            'rouge' => 'Pas de verrouillage (genoux, épaules)',
            'bleu' => 'Redescente / barre soutenue sur les cuisses',
            'jaune' => 'Autre (signaux, barre lâchée, pieds…)',
        ],
    ];

    public function __construct(private AttemptService $attemptService) {}

    /**
     * Take a position for this device. Refused while another device holds
     * it, unless « force » (a tablet that died).
     */
    public function claim(Competition $competition, string $post, string $device, bool $force = false): void
    {
        $this->assertPost($competition, $post);
        $holder = Cache::get($this->postKey($competition, $post));

        if ($holder !== null && $holder !== $device && ! $force) {
            throw new DomainActionException('Ce poste est déjà pris par un autre appareil.');
        }

        Cache::put($this->postKey($competition, $post), $device, self::POST_TTL_SECONDS);
    }

    /** The device still holds its position (refreshed at each check-in). */
    public function holds(Competition $competition, string $post, string $device): bool
    {
        if (Cache::get($this->postKey($competition, $post)) !== $device) {
            return false;
        }

        Cache::put($this->postKey($competition, $post), $device, self::POST_TTL_SECONDS);

        return true;
    }

    /** Positions currently held by a device. */
    public function takenPosts(Competition $competition): array
    {
        return array_values(array_filter($competition->refereePosts(), fn (string $post) => Cache::has($this->postKey($competition, $post))));
    }

    /**
     * Light of one referee on the attempt on the platform. It can change
     * until every referee has voted; then the decision is taken.
     */
    public function vote(Competition $competition, string $post, bool $white, array $cards = []): Attempt
    {
        $this->assertPost($competition, $post);

        $cards = array_values(array_unique($cards));
        if (array_diff($cards, ['rouge', 'bleu', 'jaune'])) {
            throw new DomainActionException('Carton inconnu.');
        }
        if (! $white && $cards === []) {
            throw new DomainActionException('Choisissez au moins un carton pour une lampe rouge.');
        }

        return DB::transaction(function () use ($competition, $post, $white, $cards) {
            $competition = Competition::query()->whereKey($competition->id)->lockForUpdate()->firstOrFail();
            $attempt = $competition->essai_en_cours_id
                ? Attempt::query()->whereKey($competition->essai_en_cours_id)->lockForUpdate()->first()
                : null;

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
            2 => $whites === 2,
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

    private function postKey(Competition $competition, string $post): string
    {
        return "arbitre-poste:{$competition->id}:{$post}";
    }
}
