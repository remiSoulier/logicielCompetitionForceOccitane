<?php

namespace Tests\Feature;

use App\Models\Athlete;
use App\Models\Competition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Competition format and movement: max reps on the squat, the bench press,
 * the deadlift or a free movement, next to the IPF formats.
 */
class CompetitionFormatTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();
        $this->admin = User::factory()->create();
    }

    private function competition(array $attributes = []): Competition
    {
        $competition = Competition::factory()->create($attributes)->fresh();
        session(['current_competition_id' => $competition->id]);

        return $competition;
    }

    public function test_an_existing_competition_is_a_max_reps_on_the_bench_press(): void
    {
        $competition = $this->competition();

        $this->assertSame('max_reps', $competition->format);
        $this->assertSame('bench', $competition->mouvement);
        $this->assertSame('Développé couché', $competition->mouvementLabel());
        $this->assertTrue($competition->usesRack());
        $this->assertTrue($competition->hasGeneralRanking());
    }

    public function test_a_max_reps_can_be_created_on_another_movement(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/competitions', ['nom' => 'Deadlift reps', 'date' => '2027-03-14', 'format' => 'max_reps', 'mouvement' => 'deadlift'])
            ->assertSessionHasNoErrors();

        $competition = Competition::where('nom', 'Deadlift reps')->firstOrFail();
        $this->assertSame('deadlift', $competition->mouvement);
        $this->assertSame('Soulevé de terre', $competition->mouvementLabel());
        $this->assertFalse($competition->usesRack());
        $this->assertFalse($competition->hasGeneralRanking());

        $this->actingAs($this->admin)->get('/admin/competitions')->assertSee('Max reps — Soulevé de terre');
    }

    public function test_a_free_movement_needs_a_name(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/competitions', ['nom' => 'Tractions', 'date' => '2027-03-14', 'mouvement' => 'libre'])
            ->assertSessionHasErrors('mouvement_libelle');

        $this->actingAs($this->admin)
            ->post('/admin/competitions', ['nom' => 'Tractions', 'date' => '2027-03-14', 'mouvement' => 'libre', 'mouvement_libelle' => 'Tractions lestées'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Tractions lestées', Competition::where('nom', 'Tractions')->firstOrFail()->mouvementLabel());
    }

    public function test_the_name_of_a_free_movement_is_dropped_for_another_movement(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/competitions', ['nom' => 'Squat', 'date' => '2027-03-14', 'mouvement' => 'squat', 'mouvement_libelle' => 'Oublié'])
            ->assertSessionHasNoErrors();

        $this->assertNull(Competition::where('nom', 'Squat')->firstOrFail()->mouvement_libelle);
    }

    public function test_the_ipf_formats_are_offered(): void
    {
        $this->actingAs($this->admin)->get('/admin/competitions/create')
            ->assertSee('Force athlétique IPF (3 mouvements)')
            ->assertSee('Bench only IPF')
            ->assertDontSee('préparation seulement');
    }

    public function test_the_movement_can_change_while_in_preparation_only(): void
    {
        $competition = $this->competition();
        $form = ['nom' => $competition->nom, 'date' => '2027-03-14'];

        $this->actingAs($this->admin)
            ->put("/admin/competitions/{$competition->id}", $form + ['mouvement' => 'squat'])
            ->assertSessionHasNoErrors();
        $this->assertSame('squat', $competition->fresh()->mouvement);

        $competition->update(['statut' => 'en_cours']);

        $this->actingAs($this->admin)
            ->put("/admin/competitions/{$competition->id}", $form + ['mouvement' => 'bench'])
            ->assertSessionHas('error');
        $this->assertSame('squat', $competition->fresh()->mouvement);

        // The rest of the form still saves (the locked selects are not sent).
        $this->actingAs($this->admin)
            ->put("/admin/competitions/{$competition->id}", ['nom' => 'Renommée', 'date' => '2027-03-14'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Renommée', $competition->fresh()->nom);
    }

    public function test_without_a_rack_the_weigh_in_is_the_bodyweight_only(): void
    {
        $competition = $this->competition(['mouvement' => 'deadlift']);
        $athlete = Athlete::factory()->create(['competition_id' => $competition->id, 'sexe' => 'M', 'poids' => null]);

        $this->actingAs($this->admin)->get('/admin/pesee')->assertOk()->assertDontSee('Sécurités');

        $this->actingAs($this->admin)
            ->patchJson("/admin/pesee/{$athlete->id}", ['poids' => 92.4])
            ->assertOk()
            ->assertJsonPath('complete', true);

        $this->assertTrue($athlete->fresh()->isWeighedIn());
    }

    public function test_the_racks_are_set_on_their_own_page(): void
    {
        $competition = $this->competition(['mouvement' => 'squat']);
        $athlete = Athlete::factory()->create(['competition_id' => $competition->id, 'sexe' => 'M', 'poids' => null]);

        // The weigh-in: bodyweight only; the racks have their page.
        $this->actingAs($this->admin)->get('/admin/pesee')->assertOk()->assertSee('Poids de corps')->assertDontSee('data-field="hauteur_rack"', false);
        // No safeties at the squat: the rack height only.
        $this->actingAs($this->admin)->get('/admin/racks')->assertOk()->assertSee('data-field="hauteur_rack"', false)
            ->assertDontSee('Sécurités')->assertDontSee('data-field="poids"', false)->assertSee('racks réglés');

        $this->actingAs($this->admin)
            ->patchJson("/admin/pesee/{$athlete->id}", ['poids' => 92.4])
            ->assertOk()
            ->assertJsonPath('complete', true)        // weighed in…
            ->assertJsonPath('racks_complete', false); // …rack still to set
        $this->actingAs($this->admin)
            ->patchJson("/admin/pesee/{$athlete->id}", ['hauteur_rack' => '12'])
            ->assertJsonPath('racks_complete', true);
    }

    public function test_no_racks_page_without_a_rack(): void
    {
        $this->competition(['mouvement' => 'libre', 'mouvement_libelle' => 'Dips']);

        $this->actingAs($this->admin)->get('/admin/racks')->assertRedirect('/admin/pesee');
        $this->actingAs($this->admin)->get('/admin/pesee')->assertDontSee('/admin/racks', false);
    }

    public function test_the_bench_press_keeps_its_safeties(): void
    {
        $competition = $this->competition(['mouvement' => 'bench']);
        Athlete::factory()->create(['competition_id' => $competition->id, 'sexe' => 'M', 'poids' => null]);

        $this->actingAs($this->admin)->get('/admin/racks')->assertOk()->assertSee('Sécurités');
    }

    public function test_ipf_squat_has_no_safeties(): void
    {
        $competition = $this->competition(['format' => 'force_3', 'mouvement' => 'bench']);
        Athlete::factory()->create(['competition_id' => $competition->id, 'sexe' => 'M', 'poids' => null, 'bar_id' => null]);

        $this->actingAs($this->admin)->get('/admin/racks')->assertOk()
            ->assertSee('Rack squat')->assertDontSee('Sécurités squat')->assertSee('Sécurités bench');
    }

    public function test_the_screens_get_the_movement(): void
    {
        $this->competition(['mouvement' => 'libre', 'mouvement_libelle' => 'Dips']);

        $this->getJson('/api/competition/live')
            ->assertOk()
            ->assertJsonPath('competition.format', 'max_reps')
            ->assertJsonPath('competition.mouvement', 'libre')
            ->assertJsonPath('competition.mouvement_libelle', 'Dips')
            ->assertJsonPath('competition.rack', false)
            ->assertJsonPath('competition.en_place', 'Sur le plateau')
            ->assertJsonPath('competition.classement_general', false);
    }

    public function test_no_general_ranking_outside_the_bench_press(): void
    {
        $competition = $this->competition(['mouvement' => 'squat', 'statut' => 'en_cours']);
        $bar = $competition->bars()->create(['sexe' => 'M', 'charge' => 100, 'ordre' => 0]);
        Athlete::factory()->create(['competition_id' => $competition->id, 'sexe' => 'M', 'poids' => 90, 'bar_id' => $bar->id, 'statut' => 'termine']);

        $this->getJson('/api/competition/ranking')->assertOk()->assertJsonPath('general', []);
    }
}
