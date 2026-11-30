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
 * Warm-up room screen: the next athletes waiting, in passage order.
 */
class ChauffeTest extends TestCase
{
    use RefreshDatabase;

    private Competition $competition;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();

        $this->competition = Competition::factory()->create(['statut' => 'en_cours', 'date' => '2026-11-30']);
        session(['current_competition_id' => $this->competition->id]);
    }

    private function athlete(array $attributes = []): Athlete
    {
        return Athlete::factory()->create(array_merge(
            ['competition_id' => $this->competition->id, 'sexe' => 'M', 'date_naissance' => '1995-04-15', 'poids' => 80],
            $attributes,
        ));
    }

    public function test_the_warm_up_screen_is_public(): void
    {
        $this->followingRedirects()->get('/chauffe')->assertOk()->assertSee('Salle de chauffe');
    }

    public function test_it_lists_the_waiting_athletes_in_passage_order_with_their_rank(): void
    {
        $this->athlete(['nom' => 'Second', 'ordre_passage' => 2]);
        $this->athlete(['nom' => 'Premier', 'ordre_passage' => 1]);
        $this->athlete(['nom' => 'Forfait', 'ordre_passage' => 3, 'statut' => 'forfait']);
        $this->athlete(['nom' => 'Fini', 'ordre_passage' => 0, 'statut' => 'termine']);

        $this->getJson('/api/competition/chauffe')
            ->assertOk()
            ->assertJsonCount(2, 'attente')
            ->assertJsonPath('attente.0.nom', 'Premier')
            ->assertJsonPath('attente.0.rang', 1)
            ->assertJsonPath('attente.1.nom', 'Second')
            ->assertJsonPath('attente.1.rang', 2)
            ->assertJsonPath('currentAthlete', null);
    }

    public function test_the_athlete_on_the_bench_is_apart_and_the_ranks_start_after_them(): void
    {
        $first = $this->athlete(['nom' => 'Premier', 'ordre_passage' => 1]);
        $this->athlete(['nom' => 'Second', 'ordre_passage' => 2]);
        app(PassageService::class)->start($first);

        $this->getJson('/api/competition/chauffe')
            ->assertJsonPath('currentAthlete.nom', 'Premier')
            ->assertJsonCount(1, 'attente')
            ->assertJsonPath('attente.0.nom', 'Second')
            ->assertJsonPath('attente.0.rang', 1);
    }

    public function test_it_shows_n_athletes_and_their_group(): void
    {
        $group = $this->competition->passageGroups()->create(['nom' => 'Groupe 1', 'ordre' => 1]);
        foreach (range(1, 5) as $order) {
            $this->athlete(['ordre_passage' => $order, 'passage_group_id' => $order <= 2 ? $group->id : null]);
        }

        $this->getJson('/api/competition/chauffe?n=3')
            ->assertJsonCount(3, 'attente')
            ->assertJsonPath('attente.0.groupe', 'Groupe 1')
            ->assertJsonPath('attente.1.groupe', 'Groupe 1')
            ->assertJsonPath('attente.2.groupe', null);

        // 12 by default.
        $this->getJson('/api/competition/chauffe')->assertJsonCount(5, 'attente');
    }

    public function test_without_competition_the_list_is_empty(): void
    {
        session()->forget('current_competition_id');
        Competition::query()->delete();

        $this->getJson('/api/competition/chauffe')
            ->assertOk()
            ->assertJsonPath('competition', null)
            ->assertJsonPath('attente', []);
    }

    public function test_changing_the_order_tells_the_screens_at_once(): void
    {
        $athlete = $this->athlete(['ordre_passage' => 1]);
        $admin = User::factory()->create();

        $this->actingAs($admin)->post("/admin/athletes/{$athlete->id}/forfait")->assertRedirect();
        Event::assertDispatched(CompetitionUpdated::class);
    }

    public function test_looking_at_the_order_does_not_broadcast(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin/ordre-passage')->assertOk();

        Event::assertNotDispatched(CompetitionUpdated::class);
    }
}
