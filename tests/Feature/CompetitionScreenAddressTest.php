<?php

namespace Tests\Feature;

use App\Models\Competition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Each competition has its own screen addresses (/c/{code}/…): several
 * competitions can run at the same time, each screen shows its own.
 */
class CompetitionScreenAddressTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_competition_gets_a_public_code(): void
    {
        $first = Competition::factory()->create();
        $second = Competition::factory()->create();

        $this->assertMatchesRegularExpression('/^[a-z2-9]{6}$/', $first->code_public);
        $this->assertNotSame($first->code_public, $second->code_public);
    }

    public function test_each_screen_shows_its_own_competition(): void
    {
        $open = Competition::factory()->create(['nom' => 'Open de printemps', 'statut' => 'en_cours']);
        $club = Competition::factory()->create(['nom' => 'Challenge du club', 'statut' => 'en_cours']);

        $this->get("/c/{$club->code_public}/live")->assertOk()->assertSee('Challenge du club')->assertDontSee('Open de printemps');
        $this->getJson("/c/{$open->code_public}/api/live")->assertOk()->assertJsonPath('competition.nom', 'Open de printemps');
        $this->getJson("/c/{$club->code_public}/api/live")->assertOk()->assertJsonPath('competition.nom', 'Challenge du club');
        $this->get("/c/{$open->code_public}/classement")->assertOk();
        $this->get("/c/{$open->code_public}/chargeurs")->assertOk();
        $this->get("/c/{$open->code_public}/chauffe")->assertOk();
        $this->get("/c/{$open->code_public}/ecran/passage")->assertOk();
    }

    public function test_an_unknown_code_is_not_found(): void
    {
        Competition::factory()->create();

        $this->get('/c/inconnu/live')->assertNotFound();
        $this->getJson('/c/inconnu/api/live')->assertNotFound();
    }

    public function test_former_addresses_lead_to_the_competition_in_progress(): void
    {
        Competition::factory()->create(['statut' => 'terminee']);
        $current = Competition::factory()->create(['statut' => 'en_cours']);

        $this->get('/live')->assertRedirect("/c/{$current->code_public}/live");
        $this->get('/ecran/pause')->assertRedirect("/c/{$current->code_public}/ecran/pause");
        $this->get('/chauffe?n=15')->assertRedirect("/c/{$current->code_public}/chauffe?n=15");
        $this->get('/classement')->assertRedirect("/c/{$current->code_public}/classement");
    }

    public function test_without_any_competition_the_former_address_explains_it(): void
    {
        $this->get('/live')->assertOk()->assertSee('Aucune compétition configurée');
    }

    public function test_the_menu_and_the_devices_page_give_the_competition_addresses(): void
    {
        $competition = Competition::factory()->create();
        session(['current_competition_id' => $competition->id]);
        config(['services.reseau_local.adresse' => '10.0.0.5:8000']);

        $this->actingAs(User::factory()->create())->get('/admin')
            ->assertSee("/c/{$competition->code_public}/live")
            ->assertSee("/c/{$competition->code_public}/ecran/passage");
        $this->actingAs(User::factory()->create())->get('http://localhost:8000/appareils')
            ->assertSee("http://10.0.0.5:8000/c/{$competition->code_public}/chargeurs");
    }
}
