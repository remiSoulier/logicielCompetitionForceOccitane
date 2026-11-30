<?php

namespace Tests\Feature;

use App\Events\CompetitionUpdated;
use App\Models\Athlete;
use App\Models\Competition;
use App\Models\User;
use App\Services\PassageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Break between groups: countdown driven from the « Pause » page.
 */
class PauseTest extends TestCase
{
    use RefreshDatabase;

    private Competition $competition;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();
        $this->freezeSecond();

        $this->competition = Competition::factory()->create(['statut' => 'en_cours']);
    }

    private function action(array $data)
    {
        return $this->asRegie($this->competition)->postJson('/pause/gestion', $data);
    }

    private function pause(): array
    {
        return $this->getJson('/api/competition/live')->json('competition.pause');
    }

    public function test_the_break_is_driven_from_the_regie_page(): void
    {
        $this->postJson('/pause/gestion', ['action' => 'terminer'])->assertUnauthorized();

        $this->asRegie($this->competition)->get('/regie')->assertOk()->assertSee('Pause entre deux groupes')->assertSee('Démarrer la pause');

        // Former addresses.
        $this->asRegie($this->competition)->get('/pause/gestion')->assertRedirect(route('regie.index').'#pause');
        $this->get('/pause')->assertRedirect(route('ecran', 'pause'));
    }

    public function test_the_screens_are_public_one_per_scene(): void
    {
        foreach (['/live' => 'salle', '/ecran/preparation' => 'preparation', '/ecran/passage' => 'passage', '/ecran/pause' => 'pause'] as $url => $mode) {
            $this->followingRedirects()->get($url)->assertOk()->assertSee("data-mode=\"{$mode}\"", false);
        }

        $this->get('/ecran/autre')->assertNotFound();
    }

    public function test_the_passage_screen_gets_the_last_result_between_two_lifts(): void
    {
        $athlete = Athlete::factory()->create(['competition_id' => $this->competition->id, 'nom' => 'Garcia']);
        $passages = app(PassageService::class);
        $passage = $passages->start($athlete);
        $passages->increment($passage);
        $passages->increment($passage->fresh());
        $passages->finish($passage->fresh());

        $this->getJson('/api/competition/live')
            ->assertJsonPath('currentPassage', null)
            ->assertJsonPath('previousAthlete.nom', 'Garcia')
            ->assertJsonPath('previousPassage.repetitions', 2);
    }

    public function test_a_break_counts_down_and_is_announced_to_the_screens(): void
    {
        $this->action(['action' => 'demarrer', 'minutes' => 10, 'message' => 'Pause déjeuner'])
            ->assertOk()
            ->assertJsonPath('pause.statut', 'en_cours')
            ->assertJsonPath('pause.restant', 600);

        Event::assertDispatched(CompetitionUpdated::class);
        $this->assertSame(['en_cours', 600, 'Pause déjeuner'], [$this->pause()['statut'], $this->pause()['restant'], $this->pause()['message']]);
        $this->assertNotNull($this->getJson('/api/competition/live')->json('serveurMaintenant'));

        $this->travel(4)->minutes();
        $this->assertSame(360, $this->pause()['restant']);

        $this->travel(7)->minutes();
        $this->assertSame(['depassee', 0], [$this->pause()['statut'], $this->pause()['restant']]);
    }

    public function test_the_countdown_can_be_stopped_and_resumed(): void
    {
        $this->action(['action' => 'demarrer', 'minutes' => 10]);
        $this->travel(2)->minutes();

        $this->action(['action' => 'suspendre'])->assertJsonPath('pause.statut', 'suspendue')->assertJsonPath('pause.restant', 480);

        // Stopped: time does not run.
        $this->travel(5)->minutes();
        $this->assertSame(480, $this->pause()['restant']);

        $this->action(['action' => 'reprendre'])->assertJsonPath('pause.statut', 'en_cours');
        $this->travel(1)->minutes();
        $this->assertSame(420, $this->pause()['restant']);
    }

    public function test_time_can_be_added_or_removed_but_never_below_zero(): void
    {
        $this->action(['action' => 'demarrer', 'minutes' => 5]);

        $this->action(['action' => 'ajuster', 'secondes' => 60])->assertJsonPath('pause.restant', 360);
        $this->action(['action' => 'ajuster', 'secondes' => -600])->assertJsonPath('pause.restant', 0);

        $this->action(['action' => 'suspendre']);
        $this->action(['action' => 'ajuster', 'secondes' => 300])->assertJsonPath('pause.restant', 300);
    }

    public function test_ending_the_break_or_starting_the_next_passage_clears_it(): void
    {
        $this->action(['action' => 'demarrer', 'minutes' => 10]);
        $this->action(['action' => 'terminer'])->assertJsonPath('pause.statut', 'aucune');

        $this->action(['action' => 'demarrer', 'minutes' => 10]);
        app(PassageService::class)->start(Athlete::factory()->create(['competition_id' => $this->competition->id]));

        $this->assertSame('aucune', $this->pause()['statut']);
    }

    public function test_the_break_announces_the_group_that_comes_next(): void
    {
        $group = $this->competition->passageGroups()->create(['nom' => 'Groupe 2', 'ordre' => 1]);
        Athlete::factory()->create(['competition_id' => $this->competition->id, 'passage_group_id' => $group->id]);

        $this->assertNull($this->getJson('/api/competition/live')->json('prochainGroupe'));

        $this->action(['action' => 'demarrer', 'minutes' => 10]);
        $this->getJson('/api/competition/live')->assertJsonPath('prochainGroupe', 'Groupe 2');
    }

    public function test_wrong_actions_are_refused_with_a_message(): void
    {
        $this->action(['action' => 'demarrer', 'minutes' => 0])->assertUnprocessable()->assertJsonValidationErrors('minutes');
        $this->action(['action' => 'suspendre'])->assertUnprocessable()->assertJsonPath('message', 'Le minuteur n\'est pas en marche.');
        $this->action(['action' => 'ajuster', 'secondes' => 60])->assertUnprocessable()->assertJsonPath('message', 'Aucune pause en cours.');

        // Closed: the tablet's code no longer works; the organiser gets the reason.
        $this->competition->update(['statut' => 'terminee']);
        $this->action(['action' => 'demarrer', 'minutes' => 5])->assertUnauthorized();
        $this->actingAs(User::factory()->create())->withSession(['current_competition_id' => $this->competition->id])
            ->postJson('/pause/gestion', ['action' => 'demarrer', 'minutes' => 5])
            ->assertUnprocessable()->assertJsonPath('message', 'La compétition est terminée.');
    }
}
