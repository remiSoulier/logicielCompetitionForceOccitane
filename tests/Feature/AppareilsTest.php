<?php

namespace Tests\Feature;

use App\Models\Competition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * « Connecter un appareil » : QR codes of every screen for the local network.
 */
class AppareilsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        session(['current_competition_id' => Competition::factory()->create()->id]);
        config(['services.reseau_local.adresse' => null, 'services.classement_en_ligne.url' => null]);
    }

    public function test_the_page_needs_an_organiser_account(): void
    {
        $this->get('/appareils')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/appareils')->assertOk();
    }

    public function test_opened_from_another_device_it_uses_the_address_of_the_request(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('http://192.168.1.32:8000/appareils')
            ->assertOk()
            ->assertSee('http://192.168.1.32:8000/regie')
            ->assertSee('http://192.168.1.32:8000/c/'.Competition::first()->code_public.'/ecran/passage')
            ->assertSee('QR code de Régie');
    }

    public function test_opened_on_the_server_itself_it_uses_the_address_given_by_the_launcher(): void
    {
        config(['services.reseau_local.adresse' => '10.0.0.5:8000']);

        $this->actingAs(User::factory()->create())
            ->get('http://localhost:8000/appareils')
            ->assertSee('http://10.0.0.5:8000/c/'.Competition::first()->code_public.'/live');
    }

    public function test_without_any_network_address_it_explains_what_to_do(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('http://localhost:8000/appareils')
            ->assertSee('Adresse du serveur sur le réseau inconnue')
            ->assertDontSee('QR code de Régie');
    }

    public function test_it_offers_the_public_online_page_for_the_audience(): void
    {
        config(['services.classement_en_ligne.url' => 'https://classement-force-occitane.vercel.app/api/classement']);

        $this->actingAs(User::factory()->create())
            ->get('http://192.168.1.32:8000/appareils')
            ->assertSee('Classement public')
            ->assertSee('https://classement-force-occitane.vercel.app/');
    }

    public function test_it_gives_the_competitions_own_online_page_when_published(): void
    {
        config(['services.classement_en_ligne.url' => 'https://classement-force-occitane.vercel.app/api/classement']);
        $admin = User::factory()->create();
        $competition = Competition::factory()->create(['user_id' => $admin->id, 'en_ligne' => true]);
        $this->actingAs($admin)->post("/admin/competitions/{$competition->id}/entrer");

        $this->actingAs($admin)->get('http://192.168.1.32:8000/appareils')
            ->assertSee("https://classement-force-occitane.vercel.app/c/{$competition->code_public}");
    }
}
