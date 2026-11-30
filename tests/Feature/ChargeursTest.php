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
 * Loaders' screen and the weigh-in that feeds it with the bench settings.
 */
class ChargeursTest extends TestCase
{
    use RefreshDatabase;

    private Competition $competition;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();

        $this->competition = Competition::factory()->create(['statut' => 'en_cours', 'date' => '2026-11-30']);
        $this->competition->weightCategories()->create(['sexe' => 'M', 'nom' => '-83 kg', 'poids_min' => 74.01, 'poids_max' => 83, 'ordre' => 0]);
        $this->competition->weightCategories()->create(['sexe' => 'M', 'nom' => '-93 kg', 'poids_min' => 83.01, 'poids_max' => 93, 'ordre' => 1]);
        $this->competition->ageCategories()->create(['nom' => 'Senior', 'age_min' => 24, 'age_max' => 39, 'ordre' => 0]);
        session(['current_competition_id' => $this->competition->id]);
    }

    private function athlete(array $attributes = []): Athlete
    {
        return Athlete::factory()->create(array_merge(
            ['competition_id' => $this->competition->id, 'sexe' => 'M', 'date_naissance' => '1995-04-15', 'poids' => 80],
            $attributes,
        ));
    }

    public function test_the_loaders_screen_is_public(): void
    {
        $this->followingRedirects()->get('/chargeurs')->assertOk()->assertSee('Chargeurs');
    }

    public function test_the_live_state_gives_the_bench_settings_of_the_next_two_athletes(): void
    {
        $this->athlete(['nom' => 'Premier', 'ordre_passage' => 1, 'hauteur_rack' => '12', 'hauteur_securites' => '4']);
        $this->athlete(['nom' => 'Second', 'ordre_passage' => 2, 'hauteur_rack' => '9+']);
        $this->athlete(['nom' => 'Troisième', 'ordre_passage' => 3]);

        $this->getJson('/api/competition/live')
            ->assertOk()
            ->assertJsonPath('nextAthlete.nom', 'Premier')
            ->assertJsonPath('nextAthlete.hauteur_rack', '12')
            ->assertJsonPath('nextAthlete.hauteur_securites', '4')
            ->assertJsonPath('followingAthlete.nom', 'Second')
            ->assertJsonPath('followingAthlete.hauteur_rack', '9+')
            ->assertJsonPath('followingAthlete.hauteur_securites', null);
    }

    public function test_the_live_state_tells_the_plates_to_load_with_the_competition_bar(): void
    {
        $this->competition->update(['poids_barre' => 20, 'poids_collier' => 0]);
        $bar = $this->competition->bars()->create(['sexe' => 'M', 'charge' => 150]);
        $this->athlete(['bar_id' => $bar->id]);

        $plates = $this->getJson('/api/competition/live')->assertJsonPath('nextAthlete.chargement.possible', true)
            ->json('nextAthlete.chargement.disques');

        // 150 = 20 + 2 × (25 + 25 + 15).
        $this->assertSame([2, 0, 1], array_column(array_slice($plates, 0, 3), 'nombre'));
    }

    public function test_the_competition_form_records_the_bar_and_collar_weights(): void
    {
        $this->actingAs(User::factory()->create())
            ->put("/admin/competitions/{$this->competition->id}", [
                'nom' => 'Challenge', 'date' => '2026-11-30', 'poids_barre' => 20, 'poids_collier' => 0,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(['20.00', '0.00'], [$this->competition->fresh()->poids_barre, $this->competition->fresh()->poids_collier]);
    }

    public function test_during_a_passage_the_next_athlete_is_the_one_after_the_bench(): void
    {
        $first = $this->athlete(['nom' => 'Premier', 'ordre_passage' => 1]);
        $this->athlete(['nom' => 'Second', 'ordre_passage' => 2]);
        app(PassageService::class)->start($first);

        $this->getJson('/api/competition/live')
            ->assertJsonPath('currentAthlete.nom', 'Premier')
            ->assertJsonPath('nextAthlete.nom', 'Second')
            ->assertJsonPath('followingAthlete', null);
    }

    public function test_the_weigh_in_page_lists_the_athletes_for_admins_only(): void
    {
        $this->athlete(['prenom' => 'Hugo', 'nom' => 'Martin']);

        $this->actingAs(User::factory()->create())->get('/admin/pesee')->assertOk()->assertSee('Martin');
        auth()->logout();
        $this->asRegie($this->competition)->get('/admin/pesee')->assertRedirect('/login');
    }

    public function test_the_weigh_in_saves_the_settings_and_recomputes_the_automatic_weight_category(): void
    {
        $athlete = $this->athlete();
        $athlete->update(['weight_category_id' => $this->competition->weightCategories()->where('nom', '-83 kg')->value('id')]);

        $this->actingAs(User::factory()->create())
            ->patchJson("/admin/pesee/{$athlete->id}", ['poids' => 85.4, 'hauteur_rack' => '12', 'hauteur_securites' => '4'])
            ->assertOk()
            ->assertJsonPath('weight_category', 'Hommes -93 kg');

        $athlete->refresh();
        $this->assertSame(['12', '4', '85.40', '-93 kg'], [$athlete->hauteur_rack, $athlete->hauteur_securites, $athlete->poids, $athlete->weightCategory->nom]);
        Event::assertDispatched(CompetitionUpdated::class);
    }

    public function test_the_weigh_in_keeps_a_weight_category_chosen_by_hand(): void
    {
        $manual = $this->competition->weightCategories()->where('nom', '-83 kg')->value('id');
        $athlete = $this->athlete(['weight_category_id' => $manual, 'weight_category_manual' => true]);

        $this->actingAs(User::factory()->create())
            ->patchJson("/admin/pesee/{$athlete->id}", ['poids' => 88, 'hauteur_rack' => null, 'hauteur_securites' => null])
            ->assertOk();

        $this->assertSame($manual, $athlete->fresh()->weight_category_id);
    }

    public function test_the_weigh_in_validates_the_settings(): void
    {
        $athlete = $this->athlete();

        $this->actingAs(User::factory()->create())
            ->patchJson("/admin/pesee/{$athlete->id}", ['poids' => 'lourd', 'hauteur_rack' => str_repeat('1', 11)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['poids', 'hauteur_rack']);
    }

    public function test_an_athlete_registers_without_bodyweight_and_gets_the_weight_category_at_the_weigh_in(): void
    {
        $admin = User::factory()->create();
        $bar = $this->competition->bars()->create(['sexe' => 'M', 'charge' => 100]);

        $this->actingAs($admin)
            ->post('/admin/athletes', [
                'prenom' => 'Hugo', 'nom' => 'Sans-Poids', 'sexe' => 'M',
                'date_naissance' => '1995-04-15', 'poids' => '', 'bar_id' => $bar->id,
            ])
            ->assertSessionHasNoErrors();

        $athlete = Athlete::where('nom', 'Sans-Poids')->firstOrFail();
        $this->assertNull($athlete->poids);
        $this->assertNull($athlete->weight_category_id);
        $this->assertFalse($athlete->weight_category_manual);
        // The age category does not need the bodyweight.
        $this->assertSame('Senior', $athlete->ageCategory->nom);
        $this->assertFalse($athlete->isWeighedIn());

        // Not reported as "outdated": there is simply nothing to compute yet.
        $this->actingAs($admin)->get('/admin/categories')->assertDontSee('ne sont plus dans la catégorie');
        $this->actingAs($admin)->get('/admin/athletes')->assertSee('À peser');

        $this->actingAs($admin)
            ->patchJson("/admin/pesee/{$athlete->id}", ['poids' => 81.2, 'hauteur_rack' => '12', 'hauteur_securites' => '4'])
            ->assertOk()
            ->assertJsonPath('weight_category', 'Hommes -83 kg');

        $this->assertTrue($athlete->fresh()->isWeighedIn());
    }

    public function test_the_detection_preview_gives_the_age_category_without_bodyweight(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson('/admin/athletes/detect-category?sexe=M&date_naissance=1995-04-15')
            ->assertOk()
            ->assertJsonPath('weight_category_id', null)
            ->assertJsonPath('age_category', 'Senior')
            ->assertJsonPath('messages', []);
    }

    public function test_the_athlete_form_records_the_bench_settings(): void
    {
        $athlete = $this->athlete();

        $this->actingAs(User::factory()->create())
            ->put("/admin/athletes/{$athlete->id}", [
                'prenom' => $athlete->prenom, 'nom' => $athlete->nom, 'sexe' => 'M',
                'date_naissance' => '1995-04-15', 'poids' => 80, 'bar_id' => $athlete->bar_id,
                'hauteur_rack' => '11', 'hauteur_securites' => '3',
            ])
            ->assertRedirect(route('admin.athletes.index'));

        $this->assertSame(['11', '3'], [$athlete->fresh()->hauteur_rack, $athlete->fresh()->hauteur_securites]);
    }
}
