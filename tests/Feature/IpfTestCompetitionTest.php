<?php

namespace Tests\Feature;

use App\Models\Athlete;
use App\Models\Competition;
use App\Services\AttemptService;
use App\Services\CompetitionService;
use App\Services\IpfRankingService;
use Database\Seeders\IpfTestCompetitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The IPF test competitions, then a whole powerlifting meet run to the end:
 * every attempt of every flight, the declarations, and the final ranking.
 */
class IpfTestCompetitionTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_seeder_creates_one_competition_per_ipf_format(): void
    {
        $this->seed(IpfTestCompetitionSeeder::class);

        $full = Competition::where('nom', 'Test IPF 3 mouvements')->firstOrFail();
        $bench = Competition::where('nom', 'Test IPF bench only')->firstOrFail();

        $this->assertSame('force_3', $full->format);
        $this->assertSame('force_bench', $bench->format);
        $this->assertSame(14, $full->athletes()->count());
        $this->assertSame(10, $bench->athletes()->count());
        $this->assertSame(2, $full->passageGroups()->count());

        // Everyone weighed in but one athlete per sex.
        $weighed = $full->athletes()->with('attempts')->get()->filter(fn (Athlete $a) => $a->isWeighedIn());
        $this->assertSame(12, $weighed->count());
        $this->assertSame(range(1, 14), $full->athletes()->pluck('numero_tirage')->sort()->values()->all());
    }

    public function test_a_whole_powerlifting_meet_runs_to_the_final_ranking(): void
    {
        // No Event::fake() here: it would record every model read of the 108 attempts.
        $this->seed(IpfTestCompetitionSeeder::class);
        $competition = Competition::where('nom', 'Test IPF 3 mouvements')->firstOrFail();

        // The two athletes not weighed in withdraw: forfait.
        $competition->athletes()->whereNull('poids')->update(['statut' => 'forfait']);
        app(CompetitionService::class)->start($competition);

        $engine = app(AttemptService::class);
        $sequence = [];
        $attempts = 0;
        while ($next = $engine->next($competition->fresh())) {
            $sequence[] = "{$next->mouvement}-".($engine->queue($competition->fresh())['group']->nom);
            $engine->start($next);
            // Every third attempt fails; the next one is declared +5 kg after a good lift.
            $good = ++$attempts % 3 !== 0;
            $engine->decide($next, $good);
            $following = $next->athlete->attempts()->where('mouvement', $next->mouvement)->where('numero', $next->numero + 1)->first();
            if ($good && $following) {
                $engine->declare($following, (float) $next->fresh()->charge + 5);
            }
        }

        $this->assertSame(12 * 9, $attempts);
        // Lift by lift, women's flight before men's.
        $this->assertSame(['squat-Vague A — Femmes', 'squat-Vague B — Hommes', 'bench-Vague A — Femmes', 'bench-Vague B — Hommes', 'deadlift-Vague A — Femmes', 'deadlift-Vague B — Hommes'], array_values(array_unique($sequence)));
        $this->assertSame(12, $competition->athletes()->where('statut', 'termine')->count());

        $ranking = app(IpfRankingService::class)->serialize($competition);
        $this->assertNotEmpty($ranking['categories']);
        $this->assertNotEmpty($ranking['meilleurs_athletes']['F']);
        $this->assertNotEmpty($ranking['meilleurs_athletes']['M']);
        $this->assertSame(1, $ranking['meilleurs_athletes']['M'][0]['rank']);

        $this->assertNull($engine->queue($competition->fresh()));
    }
}
