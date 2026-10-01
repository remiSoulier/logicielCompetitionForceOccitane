<?php

namespace Tests\Feature;

use App\Models\Athlete;
use App\Models\Competition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_live_screen_is_public(): void
    {
        $this->get('/live')->assertOk();
    }

    public function test_the_classement_screen_is_public(): void
    {
        $this->get('/classement')->assertOk();
    }

    public function test_the_live_api_is_public(): void
    {
        Competition::factory()->create(['statut' => 'en_cours']);

        $this->getJson('/api/competition/live')->assertOk();
    }

    public function test_the_ranking_api_is_public(): void
    {
        Competition::factory()->create();

        $this->getJson('/api/competition/ranking')->assertOk()->assertJsonStructure(['groups']);
    }

    public function test_guests_are_redirected_away_from_the_admin_dashboard(): void
    {
        $this->get('/admin')->assertRedirect('/login');
    }

    public function test_guests_are_redirected_away_from_athlete_management(): void
    {
        $this->get('/admin/athletes')->assertRedirect('/login');
    }

    public function test_self_registration_is_disabled(): void
    {
        $this->get('/register')->assertNotFound();
    }

    public function test_the_ranking_api_groups_by_bar_and_category(): void
    {
        $competition = Competition::factory()->create(['statut' => 'en_cours']);
        $weight = $competition->weightCategories()->create(['sexe' => 'F', 'nom' => '-70 kg', 'ordre' => 0]);
        $age = $competition->ageCategories()->create(['nom' => 'Senior', 'ordre' => 0]);
        $bar = $competition->bars()->create(['sexe' => 'F', 'charge' => 50]);
        Athlete::factory()->create([
            'competition_id' => $competition->id, 'sexe' => 'F', 'prenom' => 'Léa', 'nom' => 'Garcia',
            'weight_category_id' => $weight->id, 'age_category_id' => $age->id, 'bar_id' => $bar->id,
        ]);

        $this->getJson('/api/competition/ranking')
            ->assertOk()
            ->assertJsonPath('groups.0.groupe.charge', 50)
            ->assertJsonPath('groups.0.groupe.sexe', 'F')
            ->assertJsonPath('groups.0.groupe.titre', 'Senior — Femmes -70 kg')
            ->assertJsonPath('groups.0.athletes.0.nom', 'Garcia');
    }

    public function test_unused_account_pages_are_gone(): void
    {
        // Outil fermé : ni inscription, ni réinitialisation par e-mail, ni vérification d'e-mail.
        foreach (['/register', '/forgot-password', '/reset-password/jeton', '/verify-email', '/confirm-password'] as $page) {
            $this->get($page)->assertNotFound();
        }

        $this->get('/login')->assertOk()->assertSee('Demande à un administrateur');
    }
}
