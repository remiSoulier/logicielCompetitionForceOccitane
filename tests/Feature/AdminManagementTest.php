<?php

namespace Tests\Feature;

use App\Models\Athlete;
use App\Models\Competition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_can_create_a_competition(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/admin/competitions', [
            'nom' => 'Challenge Développé Couché',
            'date' => '2026-11-14',
            'lieu' => 'Toulouse',
        ])->assertRedirect(route('admin.competitions.index'));

        $this->assertDatabaseHas('competitions', ['nom' => 'Challenge Développé Couché']);
    }

    public function test_creating_an_athlete_without_a_manual_category_auto_detects_it(): void
    {
        $user = User::factory()->create();
        $competition = Competition::factory()->create(['date' => '2026-09-26']);
        $weight = $competition->weightCategories()->create(['sexe' => 'M', 'nom' => '+100 kg', 'poids_min' => 100, 'poids_max' => null, 'ordre' => 0]);
        $age = $competition->ageCategories()->create(['nom' => 'Junior', 'age_min' => 18, 'age_max' => 23, 'ordre' => 0]);
        $category = $competition->competitionCategories()->create([
            'weight_category_id' => $weight->id, 'age_category_id' => $age->id, 'charge' => 100, 'ordre' => 0,
        ]);

        session(['current_competition_id' => $competition->id]);

        $this->actingAs($user)->post('/admin/athletes', [
            'prenom' => 'Thomas',
            'nom' => 'Martin',
            'sexe' => 'M',
            'date_naissance' => '2006-03-10',
            'poids' => 104.2,
            'club' => 'Toulouse Force Club',
        ])->assertRedirect(route('admin.athletes.index'));

        $athlete = Athlete::where('nom', 'Martin')->firstOrFail();
        $this->assertSame($category->id, $athlete->competition_category_id);
    }

    public function test_an_athlete_without_a_matching_category_is_saved_without_one(): void
    {
        $user = User::factory()->create();
        $competition = Competition::factory()->create(['date' => '2026-09-26']);
        $competition->weightCategories()->create(['sexe' => 'M', 'nom' => '-70 kg', 'poids_min' => null, 'poids_max' => 70, 'ordre' => 0]);
        $competition->ageCategories()->create(['nom' => 'Junior', 'age_min' => 18, 'age_max' => 23, 'ordre' => 0]);
        // No competition_category for this combination.

        session(['current_competition_id' => $competition->id]);

        $this->actingAs($user)->post('/admin/athletes', [
            'prenom' => 'Thomas',
            'nom' => 'Martin',
            'sexe' => 'M',
            'date_naissance' => '2006-03-10',
            'poids' => 104.2,
        ])->assertRedirect(route('admin.athletes.index'));

        $athlete = Athlete::where('nom', 'Martin')->firstOrFail();
        $this->assertNull($athlete->competition_category_id);
    }

    public function test_a_forfait_athlete_is_excluded_from_the_ordre_de_passage_screen(): void
    {
        $user = User::factory()->create();
        $competition = Competition::factory()->create();
        session(['current_competition_id' => $competition->id]);

        $active = Athlete::factory()->create(['competition_id' => $competition->id, 'statut' => 'a_venir', 'nom' => 'EnLice']);
        Athlete::factory()->create(['competition_id' => $competition->id, 'statut' => 'forfait', 'nom' => 'Forfait']);

        $response = $this->actingAs($user)->get('/admin/ordre-passage');

        $response->assertOk();
        $response->assertSee('EnLice');
        $response->assertDontSee('Forfait');
    }

    public function test_declaring_an_athlete_forfait_updates_their_status(): void
    {
        $user = User::factory()->create();
        $athlete = Athlete::factory()->create(['statut' => 'a_venir']);

        $this->actingAs($user)->post("/admin/athletes/{$athlete->id}/forfait")->assertRedirect();

        $this->assertSame('forfait', $athlete->fresh()->statut);
    }

    public function test_only_an_upcoming_athlete_can_be_declared_forfait(): void
    {
        $user = User::factory()->create();

        foreach (['en_cours', 'termine'] as $statut) {
            $athlete = Athlete::factory()->create(['statut' => $statut]);

            $this->actingAs($user)->post("/admin/athletes/{$athlete->id}/forfait")->assertSessionHas('error');

            $this->assertSame($statut, $athlete->fresh()->statut);
        }
    }

    public function test_restoring_a_finished_athlete_is_refused(): void
    {
        $user = User::factory()->create();
        $athlete = Athlete::factory()->create(['statut' => 'termine']);

        $this->actingAs($user)->post("/admin/athletes/{$athlete->id}/restore")->assertSessionHas('error');

        $this->assertSame('termine', $athlete->fresh()->statut);
    }
}
