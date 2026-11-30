<?php

namespace App\Services;

use App\Models\Competition;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Sends the ranking of the current competition to the online page. The
 * competition itself never waits for it: a background loop (see the
 * fo:publier-classement command) calls tick() every few seconds, and a
 * failed send (no internet in the hall) is simply retried at the next tick.
 */
class OnlineRankingPublisher
{
    /** Even when nothing changes, the page is told every minute that the Mac is alive. */
    public const HEARTBEAT_SECONDS = 60;

    private ?string $lastHash = null;

    private ?int $lastSuccessAt = null;

    public function __construct(
        private CurrentCompetitionService $currentCompetitionService,
        private RankingService $rankingService,
        private LiveStateService $liveStateService,
        private GeneralRankingService $generalRankingService,
        private IpfRankingService $ipfRankingService,
    ) {}

    public function isConfigured(): bool
    {
        return filled(config('services.classement_en_ligne.url')) && filled(config('services.classement_en_ligne.token'));
    }

    /**
     * What the online page shows: the competition and its ranking. No birth
     * date nor bodyweight: only what a published result sheet contains.
     */
    public function payload(Competition $competition): array
    {
        // IPF: categories on the total and best lifter, nothing of max reps.
        if ($competition->isIpf()) {
            return [
                'competition' => $this->liveStateService->serializeCompetition($competition),
                'groups' => [],
                'general' => [],
                'ipf' => $this->ipfRankingService->serialize($competition),
            ];
        }

        return [
            'competition' => $this->liveStateService->serializeCompetition($competition),
            'groups' => $this->rankingService->serialize($this->rankingService->rankingForCompetition($competition)),
            // Bench press only (IPF GL bench points): empty for the other movements.
            'general' => $competition->hasGeneralRanking()
                ? $this->generalRankingService->serialize($this->generalRankingService->ranking($competition))
                : [],
            // Every passage group with all its athletes, for the « Par groupe » tab.
            'passage_groupes' => $this->generalRankingService->passageGroups($competition),
        ];
    }

    /**
     * One step of the loop. Returns "publie" (sent, the ranking changed),
     * "maintenu" (sent unchanged, heartbeat), "inchange" (nothing to send),
     * "aucune" (no competition) or "echec: <reason>".
     */
    public function tick(): string
    {
        try {
            $competition = $this->currentCompetitionService->get();

            if (! $competition) {
                return 'aucune';
            }

            $payload = $this->payload($competition);
            $hash = md5(json_encode($payload));
            $changed = $hash !== $this->lastHash;

            if (! $changed && $this->lastSuccessAt !== null && now()->getTimestamp() - $this->lastSuccessAt < self::HEARTBEAT_SECONDS) {
                return 'inchange';
            }

            $this->send($payload + ['publie_le' => now()->toIso8601String()]);
            $this->lastHash = $hash;
            $this->lastSuccessAt = now()->getTimestamp();

            return $changed ? 'publie' : 'maintenu';
        } catch (Throwable $e) {
            return 'echec: '.$e->getMessage();
        }
    }

    /**
     * Empty the online page (after the competition, with the personal data purge).
     */
    public function clear(): void
    {
        $this->request()->delete(config('services.classement_en_ligne.url'))->throw();
        $this->lastHash = null;
    }

    private function send(array $payload): void
    {
        $this->request()->post(config('services.classement_en_ligne.url'), $payload)->throw();
    }

    private function request()
    {
        return Http::withToken(config('services.classement_en_ligne.token'))
            ->acceptJson()
            ->connectTimeout(4)
            ->timeout(8);
    }
}
