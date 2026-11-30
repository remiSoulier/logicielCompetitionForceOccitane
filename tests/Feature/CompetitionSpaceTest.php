<?php

namespace Tests\Feature;

use App\Models\Athlete;
use App\Models\Competition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Each competition belongs to its admin; the administration starts from
 * the list of their competitions, « → » enters one, « ← Sortir » leaves it.
 */
class CompetitionSpaceTest extends TestCase
{
    use RefreshDatabase;

    private User $alice;

    private User $bruno;

    protected function setUp(): void
    {
        parent::setUp();
        $this->alice = User::factory()->create(['name' => 'Alice']);
        $this->bruno = User::factory()->create(['name' => 'Bruno']);
    }

    private function competitionOf(User $owner, array $attributes = []): Competition
    {
        return Competition::factory()->create(['user_id' => $owner->id] + $attributes);
    }

    public function test_an_admin_lists_only_their_competitions(): void
    {
        $this->competitionOf($this->alice, ['nom' => 'Open d\'Alice', 'statut' => 'en_cours']);
        $this->competitionOf($this->bruno, ['nom' => 'Challenge de Bruno']);

        $this->actingAs($this->alice)->get('/admin/competitions')
            ->assertOk()
            ->assertSee('Open d&#039;Alice', false)
            ->assertSee('En cours')
            ->assertSee('Entrer dans Open d&#039;Alice', false)
            ->assertDontSee('Challenge de Bruno');
    }

    public function test_the_competitions_of_another_admin_are_out_of_reach(): void
    {
        $theirs = $this->competitionOf($this->bruno);
        $athlete = Athlete::factory()->create(['competition_id' => $theirs->id]);

        $this->actingAs($this->alice)->post("/admin/competitions/{$theirs->id}/entrer")->assertNotFound();
        $this->actingAs($this->alice)->get("/admin/competitions/{$theirs->id}/edit")->assertNotFound();
        $this->actingAs($this->alice)->post("/admin/competitions/{$theirs->id}/start")->assertNotFound();
        $this->actingAs($this->alice)->delete("/admin/competitions/{$theirs->id}")->assertNotFound();
        $this->actingAs($this->alice)->get("/admin/athletes/{$athlete->id}/edit")->assertNotFound();
        $this->assertModelExists($theirs);

        // A session pointing at it (old tab, crafted cookie) opens nothing.
        session(['current_competition_id' => $theirs->id]);
        $this->actingAs($this->alice)->get('/admin/athletes')->assertRedirect(route('admin.competitions.index'));
    }

    public function test_after_login_the_admin_lands_on_their_list(): void
    {
        $this->actingAs($this->alice)->get('/dashboard')->assertRedirect(route('admin.competitions.index'));

        // Outside any competition: only the list in the menu.
        $this->actingAs($this->alice)->get('/admin/competitions')
            ->assertSee('Mes compétitions')
            ->assertDontSee('Ordre de passage')
            ->assertDontSee('Sortir');
    }

    public function test_competition_pages_need_an_opened_competition(): void
    {
        $this->competitionOf($this->alice, ['statut' => 'en_cours']);

        foreach (['/admin', '/admin/athletes', '/admin/pesee', '/regie', '/appareils'] as $page) {
            $this->actingAs($this->alice)->get($page)->assertRedirect(route('admin.competitions.index'));
        }
        $this->actingAs($this->alice)->getJson('/api/regie/ipf/etat')->assertStatus(409);
    }

    public function test_enter_then_leave_a_competition(): void
    {
        $mine = $this->competitionOf($this->alice, ['nom' => 'Open de printemps', 'format' => 'force_3']);

        $this->actingAs($this->alice)->post("/admin/competitions/{$mine->id}/entrer")->assertRedirect(route('admin.dashboard'));
        $this->assertSame($mine->id, session('current_competition_id'));

        $this->actingAs($this->alice)->get('/admin')
            ->assertOk()
            ->assertSee('Open de printemps')
            ->assertSee('Force athlétique IPF (3 mouvements)')
            ->assertSee('Sortir')
            ->assertSee('Démarrer la compétition')
            ->assertSee('Réglages de la compétition');
        $this->actingAs($this->alice)->get('/dashboard')->assertRedirect(route('admin.dashboard'));

        $this->actingAs($this->alice)->post('/admin/competitions/sortir')->assertRedirect(route('admin.competitions.index'));
        $this->assertNull(session('current_competition_id'));
    }

    public function test_competitions_without_owner_stay_reachable(): void
    {
        // Demo and test data (seeders) have no owner.
        $demo = Competition::factory()->create(['nom' => 'Compétition de test', 'user_id' => null]);

        $this->actingAs($this->alice)->get('/admin/competitions')->assertSee('Compétition de test');
        $this->actingAs($this->alice)->post("/admin/competitions/{$demo->id}/entrer")->assertRedirect(route('admin.dashboard'));
    }

    public function test_a_regie_tablet_works_on_the_competition_of_its_code(): void
    {
        $mine = $this->competitionOf($this->alice, ['statut' => 'en_cours', 'nom' => 'Open d\'Alice']);

        $this->asRegie($mine)->get('/regie')->assertOk()->assertSee('Open d&#039;Alice', false);
    }
}
