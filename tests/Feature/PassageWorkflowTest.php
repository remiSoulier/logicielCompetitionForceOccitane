<?php

namespace Tests\Feature;

use App\Exceptions\DomainActionException;
use App\Models\Athlete;
use App\Models\Competition;
use App\Services\CompetitionService;
use App\Services\PassageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class PassageWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function makeAthlete(Competition $competition, array $attributes = []): Athlete
    {
        return Athlete::factory()->create(array_merge([
            'competition_id' => $competition->id,
            'statut' => 'a_venir',
        ], $attributes));
    }

    public function test_starting_a_passage_updates_athlete_competition_and_passage(): void
    {
        Event::fake();

        $competition = Competition::factory()->create(['statut' => 'en_cours']);
        $athlete = $this->makeAthlete($competition);

        $passage = app(PassageService::class)->start($athlete);

        $this->assertSame('en_cours', $passage->statut);
        $this->assertNotNull($passage->started_at);
        $this->assertSame('en_cours', $athlete->fresh()->statut);
        $this->assertSame($athlete->id, $competition->fresh()->platform()->athlete_en_cours_id);
    }

    public function test_it_refuses_to_start_a_second_passage_while_one_is_in_progress(): void
    {
        Event::fake();

        $competition = Competition::factory()->create(['statut' => 'en_cours']);
        $first = $this->makeAthlete($competition);
        $second = $this->makeAthlete($competition);

        app(PassageService::class)->start($first);

        $this->expectException(DomainActionException::class);
        app(PassageService::class)->start($second);
    }

    public function test_it_refuses_to_start_a_passage_for_a_forfait_athlete(): void
    {
        Event::fake();

        $competition = Competition::factory()->create(['statut' => 'en_cours']);
        $athlete = $this->makeAthlete($competition, ['statut' => 'forfait']);

        $this->expectException(DomainActionException::class);
        app(PassageService::class)->start($athlete);
    }

    public function test_increment_increases_repetitions_and_logs_an_event(): void
    {
        Event::fake();

        $competition = Competition::factory()->create(['statut' => 'en_cours']);
        $athlete = $this->makeAthlete($competition);
        $passage = app(PassageService::class)->start($athlete);

        $updated = app(PassageService::class)->increment($passage);

        $this->assertSame(1, $updated->repetitions);
        $this->assertDatabaseHas('repetition_events', [
            'passage_id' => $passage->id,
            'type' => 'increment',
            'ancienne_valeur' => 0,
            'nouvelle_valeur' => 1,
        ]);
    }

    public function test_decrement_decreases_repetitions(): void
    {
        Event::fake();

        $competition = Competition::factory()->create(['statut' => 'en_cours']);
        $athlete = $this->makeAthlete($competition);
        $passage = app(PassageService::class)->start($athlete);
        app(PassageService::class)->increment($passage);
        $passage = app(PassageService::class)->increment($passage);

        $updated = app(PassageService::class)->decrement($passage);

        $this->assertSame(1, $updated->repetitions);
    }

    public function test_counter_can_never_go_negative(): void
    {
        Event::fake();

        $competition = Competition::factory()->create(['statut' => 'en_cours']);
        $athlete = $this->makeAthlete($competition);
        $passage = app(PassageService::class)->start($athlete);

        $this->expectException(DomainActionException::class);
        app(PassageService::class)->decrement($passage);
    }

    public function test_incrementing_a_non_active_passage_is_refused(): void
    {
        Event::fake();

        $competition = Competition::factory()->create(['statut' => 'en_cours']);
        $athlete = $this->makeAthlete($competition);
        $passage = app(PassageService::class)->start($athlete);
        app(PassageService::class)->finish($passage);

        $this->expectException(DomainActionException::class);
        app(PassageService::class)->increment($passage->fresh());
    }

    public function test_finishing_a_passage_frees_the_competition_slot(): void
    {
        Event::fake();

        $competition = Competition::factory()->create(['statut' => 'en_cours']);
        $athlete = $this->makeAthlete($competition);
        $passage = app(PassageService::class)->start($athlete);

        $finished = app(PassageService::class)->finish($passage);

        $this->assertSame('termine', $finished->statut);
        $this->assertNotNull($finished->finished_at);
        $this->assertSame('termine', $athlete->fresh()->statut);
        $this->assertNull($competition->fresh()->platform()->athlete_en_cours_id);
    }

    public function test_next_athlete_excludes_forfeits_and_follows_ordre_passage(): void
    {
        $competition = Competition::factory()->create(['statut' => 'en_cours']);
        $this->makeAthlete($competition, ['ordre_passage' => 1, 'statut' => 'forfait']);
        $second = $this->makeAthlete($competition, ['ordre_passage' => 2, 'statut' => 'a_venir']);
        $this->makeAthlete($competition, ['ordre_passage' => 3, 'statut' => 'a_venir']);

        $next = app(CompetitionService::class)->getNextAthlete($competition);

        $this->assertSame($second->id, $next->id);
    }

    public function test_a_passage_cannot_start_outside_a_running_competition(): void
    {
        Event::fake();

        foreach (['preparation', 'terminee'] as $statut) {
            $competition = Competition::factory()->create(['statut' => $statut]);
            $athlete = $this->makeAthlete($competition);

            try {
                app(PassageService::class)->start($athlete);
                $this->fail("Un passage a démarré dans une compétition « {$statut} ».");
            } catch (DomainActionException) {
                $this->assertSame('a_venir', $athlete->fresh()->statut);
            }
        }
    }

    public function test_the_counter_is_locked_once_the_competition_is_no_longer_running(): void
    {
        Event::fake();

        $competition = Competition::factory()->create(['statut' => 'en_cours']);
        $athlete = $this->makeAthlete($competition);
        $passage = app(PassageService::class)->start($athlete);
        $competition->update(['statut' => 'terminee']);

        $this->expectException(DomainActionException::class);
        app(PassageService::class)->increment($passage);
    }

    public function test_a_passage_cannot_start_without_a_bar(): void
    {
        Event::fake();

        $competition = Competition::factory()->create(['statut' => 'en_cours']);
        $athlete = $this->makeAthlete($competition, ['bar_id' => null]);

        $this->expectException(DomainActionException::class);
        app(PassageService::class)->start($athlete);
    }
}
