<?php

namespace App\Services;

use App\Models\Competition;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Sends the ranking of each competition published online (« Publier en
 * ligne ») to its own page of the online site (…/c/{code}). The
 * competition itself never waits for it: a background loop (see the
 * fo:publier-classement command) calls tick() every few seconds, and a
 * failed send (no internet in the hall) is simply retried at the next tick.
 * Pages of competitions no longer published are removed.
 */
class OnlineRankingPublisher
{
    /** Even when nothing changes, the page is told every minute that the Mac is alive. */
    public const HEARTBEAT_SECONDS = 60;

    /** @var array<string, string> code => hash of the last ranking sent */
    private array $lastHash = [];

    /** @var array<string, int> code => time of the last successful send */
    private array $lastSuccessAt = [];

    /** @var array<string, true>|null codes online on the site; null = not read yet */
    private ?array $online = null;

    public function __construct(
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
     * One step of the loop. Returns "publie" (a ranking changed and was
     * sent), "maintenu" (sent unchanged, heartbeat), "inchange" (nothing to
     * send), "aucune" (no competition published) or "echec: <reason>".
     */
    public function tick(): string
    {
        try {
            $competitions = Competition::where('en_ligne', true)->get()->keyBy('code_public');
            $this->removeOthers(array_keys($competitions->all()));

            if ($competitions->isEmpty()) {
                return 'aucune';
            }

            $results = $competitions->map(fn (Competition $competition) => $this->publish($competition));

            return $results->contains('publie') ? 'publie' : ($results->contains('maintenu') ? 'maintenu' : 'inchange');
        } catch (Throwable $e) {
            return 'echec: '.$e->getMessage();
        }
    }

    /** Remove a competition's page now (« Retirer du site », data purge). */
    public function unpublish(Competition $competition): void
    {
        $this->remove($competition->code_public);
    }

    /** Empty the whole online site. */
    public function clear(): void
    {
        $this->request()->delete($this->url())->throw();
        $this->lastHash = $this->lastSuccessAt = [];
        $this->online = [];
    }

    private function publish(Competition $competition): string
    {
        $code = $competition->code_public;
        $payload = $this->payload($competition);
        $hash = md5(json_encode($payload));
        $changed = $hash !== ($this->lastHash[$code] ?? null);

        if (! $changed && isset($this->lastSuccessAt[$code]) && now()->getTimestamp() - $this->lastSuccessAt[$code] < self::HEARTBEAT_SECONDS) {
            return 'inchange';
        }

        $this->request()->post($this->url($code), $payload + ['publie_le' => now()->toIso8601String()])->throw();
        $this->lastHash[$code] = $hash;
        $this->lastSuccessAt[$code] = now()->getTimestamp();
        $this->online[$code] = true;

        return $changed ? 'publie' : 'maintenu';
    }

    /**
     * Pages on the site that are no longer published here (unticked, deleted
     * competition, or published before the loop restarted) are removed.
     *
     * @param  list<string>  $published
     */
    private function removeOthers(array $published): void
    {
        if ($this->online === null) {
            $listed = $this->request()->get($this->url())->throw()->json('competitions') ?? [];
            $this->online = array_fill_keys(array_column($listed, 'code'), true);
        }

        foreach (array_diff(array_keys($this->online), $published) as $code) {
            $this->remove((string) $code);
        }
    }

    private function remove(string $code): void
    {
        $this->request()->delete($this->url($code))->throw();
        unset($this->lastHash[$code], $this->lastSuccessAt[$code], $this->online[$code]);
    }

    private function url(?string $code = null): string
    {
        $url = config('services.classement_en_ligne.url');

        return $code === null ? $url : $url.'?code='.rawurlencode($code);
    }

    private function request()
    {
        return Http::withToken(config('services.classement_en_ligne.token'))
            ->acceptJson()
            ->connectTimeout(4)
            ->timeout(8);
    }
}
