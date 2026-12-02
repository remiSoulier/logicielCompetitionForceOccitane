<?php

namespace Tests\Feature;

use App\Exceptions\DomainActionException;
use App\Models\Athlete;
use App\Models\Attempt;
use App\Models\Competition;
use App\Models\Platform;
use App\Services\AttemptService;
use App\Services\CompetitionService;
use App\Services\IpfStateService;
use App\Services\LiveStateService;
use App\Services\PassageService;
use App\Services\PauseService;
use App\Services\RefereeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Platforms (step 1): every competition runs on « Plateau 1 », which holds
 * the passage state (athlete on the platform, attempt clock, break).
 */
class PlatformTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_competition_runs_on_plateau_1(): void
    {
        Event::fake();
        $competition = Competition::factory()->create();

        $this->assertSame(['Plateau 1'], $competition->plateaux()->pluck('nom')->all());
        $this->assertSame($competition->plateaux()->first()->id, $competition->platform()->id);
        // Asked again: no second platform.
        $competition->platform();
        $this->assertSame(1, Platform::where('competition_id', $competition->id)->count());
    }

    public function test_the_passage_state_and_the_break_are_kept_on_the_platform(): void
    {
        Event::fake();
        $competition = Competition::factory()->create(['statut' => 'en_cours', 'format' => 'max_reps']);
        $athlete = Athlete::factory()->create(['competition_id' => $competition->id, 'statut' => 'a_venir']);

        app(PauseService::class)->start($competition, 5, 'Reprise avec le Groupe 2');
        $this->assertSame('en_cours', $competition->fresh()->pauseState()['statut']);
        $this->assertSame('Reprise avec le Groupe 2', $competition->platform()->pause_message);

        // Starting a passage ends the break and puts the athlete on the platform.
        app(PassageService::class)->start($athlete);
        $platform = $competition->platform();
        $this->assertSame($athlete->id, $platform->athlete_en_cours_id);
        $this->assertNull($platform->pause_fin);
        $this->assertSame('aucune', $competition->fresh()->pauseState()['statut']);
    }

    public function test_a_competition_without_platform_gets_one_when_needed(): void
    {
        $competition = Competition::factory()->create();
        Platform::where('competition_id', $competition->id)->delete();

        $this->assertSame('Plateau 1', $competition->platform()->nom);
    }

    /**
     * Two platforms: group A on Plateau 1, group B on Plateau 2, and Léo
     * without a group (on Plateau 1, after its groups). One attempt each.
     *
     * @return array{0: Competition, 1: Platform, 2: Platform}
     */
    private function twoPlatforms(string $format = 'force_bench'): array
    {
        Event::fake();
        $competition = Competition::factory()->create(['statut' => 'en_cours', 'format' => $format, 'nombre_arbitres' => 1])->fresh();
        $first = $competition->platform();
        $second = $competition->plateaux()->create(['nom' => 'Plateau 2', 'ordre' => 2]);
        $groupA = $competition->passageGroups()->create(['nom' => 'A', 'ordre' => 1, 'plateau_id' => $first->id]);
        $groupB = $competition->passageGroups()->create(['nom' => 'B', 'ordre' => 2, 'plateau_id' => $second->id]);

        foreach ([['Ana', $groupA, 1, 80], ['Bea', $groupB, 2, 90], ['Cid', $groupB, 3, 100], ['Leo', null, 4, 70]] as [$nom, $group, $lot, $charge]) {
            $athlete = Athlete::factory()->create([
                'competition_id' => $competition->id, 'nom' => $nom, 'prenom' => 'X', 'sexe' => 'F', 'poids' => 60,
                'numero_tirage' => $lot, 'statut' => 'a_venir', 'passage_group_id' => $group?->id,
            ] + ($format === 'max_reps' ? [] : ['bar_id' => null]));
            if ($format !== 'max_reps') {
                $athlete->attempts()->create(['mouvement' => 'bench', 'numero' => 1, 'charge' => $charge]);
            }
        }
        if ($format !== 'max_reps') {
            app(AttemptService::class)->prepare($competition);
        }

        return [$competition, $first, $second];
    }

    public function test_each_platform_runs_its_own_flights_at_the_same_time(): void
    {
        [$competition, $first, $second] = $this->twoPlatforms();
        $engine = app(AttemptService::class);

        $onFirst = $engine->next($competition, $first);
        $onSecond = $engine->next($competition, $second);
        // Group A then Léo (no group, after the groups) on Plateau 1; group B on Plateau 2.
        $this->assertSame(['Ana', 'Bea'], [$onFirst->athlete->nom, $onSecond->athlete->nom]);
        $this->assertSame('Ana', $engine->next($competition)->athlete->nom); // the first platform by default

        // Both bars loaded at the same time.
        $engine->start($onFirst);
        $engine->start($onSecond);
        $this->assertSame([$onFirst->id, $onSecond->id], [$first->fresh()->essai_en_cours_id, $second->fresh()->essai_en_cours_id]);
        $this->assertNotNull($second->fresh()->horloge_fin);

        // Plateau 2 judges first: its platform is free, Plateau 1 still lifting.
        $engine->decide($onSecond->fresh(), true);
        $this->assertNull($second->fresh()->essai_en_cours_id);
        $this->assertSame($onFirst->id, $first->fresh()->essai_en_cours_id);
        $this->assertSame('Cid', $engine->next($competition, $second)->athlete->nom);

        // Each platform's state: its own flight, clock and last decision.
        $state = app(IpfStateService::class)->build($competition->fresh(), $second->fresh());
        $this->assertSame('B', $state['vague']);
        $this->assertSame('Bea', $state['dernier']['nom']);
        $this->assertNull($state['en_cours']);
        $this->assertSame('Ana', app(IpfStateService::class)->build($competition->fresh(), $first->fresh())['en_cours']['nom']);

        // An attempt on Plateau 2 can be redone while Plateau 1 lifts.
        $engine->grantReattempt($onSecond->fresh(), 'chargement');
        $this->assertSame('fin', $onSecond->fresh()->rejoue);

        // A competition cannot be closed while a platform is busy.
        $this->expectException(DomainActionException::class);
        app(CompetitionService::class)->close($competition->fresh());
    }

    public function test_an_attempt_out_of_turn_is_refused_on_every_platform(): void
    {
        [$competition] = $this->twoPlatforms();
        $cid = Attempt::whereHas('athlete', fn ($q) => $q->where('nom', 'Cid'))->first();

        $this->expectExceptionMessage("Ce n'est pas le tour de cet essai.");
        app(AttemptService::class)->start($cid);
    }

    public function test_the_referees_vote_on_their_platform(): void
    {
        [$competition, $first, $second] = $this->twoPlatforms();
        $engine = app(AttemptService::class);
        $engine->start($engine->next($competition, $first));
        $bea = $engine->next($competition, $second);
        $engine->start($bea);

        app(RefereeService::class)->vote($competition->fresh(), 'centre', false, ['rouge'], $second);

        $this->assertSame('refuse', $bea->fresh()->statut);
        $this->assertNotNull($first->fresh()->essai_en_cours_id);
    }

    public function test_max_reps_passages_run_in_parallel_one_per_platform(): void
    {
        [$competition, $first, $second] = $this->twoPlatforms('max_reps');
        $passages = app(PassageService::class);
        $athlete = fn (string $nom) => Athlete::where('nom', $nom)->first();

        $this->assertSame('Bea', app(CompetitionService::class)->getNextAthlete($competition, $second)->nom);
        $passageB = $passages->start($athlete('Bea'));
        $passages->start($athlete('Ana'));
        $this->assertSame([$athlete('Ana')->id, $athlete('Bea')->id], [$first->fresh()->athlete_en_cours_id, $second->fresh()->athlete_en_cours_id]);

        // Only one passage at a time on a platform.
        try {
            $passages->start($athlete('Cid'));
            $this->fail('Two passages on Plateau 2.');
        } catch (DomainActionException $e) {
            $this->assertStringContainsString('même plateau', $e->getMessage());
        }

        // Finishing on Plateau 2 frees Plateau 2 only.
        $passages->finish($passageB);
        $this->assertNull($second->fresh()->athlete_en_cours_id);
        $this->assertSame($athlete('Ana')->id, $first->fresh()->athlete_en_cours_id);
        $this->assertSame('Cid', app(LiveStateService::class)->build($competition->fresh(), $second->fresh())['nextAthlete']['nom']);
    }

    public function test_a_break_on_one_platform_only(): void
    {
        [$competition, $first, $second] = $this->twoPlatforms();

        app(PauseService::class)->start($competition, 10, null, $second);

        $this->assertSame('en_cours', $second->fresh()->pauseState()['statut']);
        $this->assertSame('aucune', $first->fresh()->pauseState()['statut']);
        $this->assertSame('B', app(PauseService::class)->nextGroupName($competition, $second));
        app(PauseService::class)->end($competition, $second);
        $this->assertSame('aucune', $second->fresh()->pauseState()['statut']);
    }
}
