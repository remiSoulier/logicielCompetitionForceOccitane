<?php

namespace Tests\Feature;

use App\Models\Athlete;
use App\Models\Competition;
use App\Models\User;
use App\Services\PassageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Competition life cycle as the admin drives it from the screens:
 * preparation → started → closed.
 */
class CompetitionLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();
        $this->admin = User::factory()->create();
    }

    public function test_a_competition_goes_from_preparation_to_closed(): void
    {
        $this->actingAs($this->admin)->get('/admin/competitions/create')->assertOk();
        $this->actingAs($this->admin)->post('/admin/competitions', ['nom' => 'Challenge 2027', 'date' => '2027-03-14', 'lieu' => 'Toulouse'])
            ->assertRedirect(route('admin.dashboard'));

        $competition = Competition::where('nom', 'Challenge 2027')->firstOrFail();
        $this->assertSame('preparation', $competition->statut);
        $this->actingAs($this->admin)->get('/admin/competitions')->assertOk()->assertSee('Challenge 2027');

        $this->actingAs($this->admin)->post("/admin/competitions/{$competition->id}/start")->assertSessionHas('success');
        $this->assertSame('en_cours', $competition->fresh()->statut);

        // Starting twice is refused with an explanation.
        $this->actingAs($this->admin)->post("/admin/competitions/{$competition->id}/start")->assertSessionHas('error');

        $this->actingAs($this->admin)->post("/admin/competitions/{$competition->id}/close")->assertSessionHas('success');
        $this->assertSame('terminee', $competition->fresh()->statut);
    }

    public function test_closing_is_refused_while_an_athlete_is_on_the_bench(): void
    {
        $competition = Competition::factory()->create(['statut' => 'en_cours']);
        $athlete = Athlete::factory()->create(['competition_id' => $competition->id]);
        app(PassageService::class)->start($athlete);

        $this->actingAs($this->admin)->post("/admin/competitions/{$competition->id}/close")->assertSessionHas('error');

        $this->assertSame('en_cours', $competition->fresh()->statut);
    }

    public function test_a_closed_competition_can_no_longer_be_edited(): void
    {
        $competition = Competition::factory()->create(['statut' => 'terminee', 'nom' => 'Édition 2025']);

        $this->actingAs($this->admin)->get("/admin/competitions/{$competition->id}/edit")->assertOk();
        $this->actingAs($this->admin)->put("/admin/competitions/{$competition->id}", ['nom' => 'Renommée', 'date' => '2025-01-01'])
            ->assertSessionHas('error');

        $this->assertSame('Édition 2025', $competition->fresh()->nom);
    }

    public function test_an_upcoming_competition_can_be_edited_entered_and_deleted(): void
    {
        $competition = Competition::factory()->create(['statut' => 'preparation']);

        $this->actingAs($this->admin)->put("/admin/competitions/{$competition->id}", ['nom' => 'Nouveau nom', 'date' => '2027-01-01'])
            ->assertRedirect(route('admin.competitions.index'));
        $this->assertSame('Nouveau nom', $competition->fresh()->nom);

        $this->actingAs($this->admin)->post("/admin/competitions/{$competition->id}/entrer")
            ->assertRedirect(route('admin.dashboard'))
            ->assertSessionHas('current_competition_id', $competition->id);

        // Deleting the competition one is in: back to the list, outside.
        $this->actingAs($this->admin)->delete("/admin/competitions/{$competition->id}")->assertRedirect(route('admin.competitions.index'));
        $this->assertModelMissing($competition);
        $this->assertNull(session('current_competition_id'));
    }

    public function test_weight_categories_are_created_and_deleted(): void
    {
        $competition = Competition::factory()->create();
        session(['current_competition_id' => $competition->id]);

        $this->actingAs($this->admin)->post('/admin/categories/weight', ['sexe' => 'F', 'nom' => '-57 kg', 'poids_min' => 52.01, 'poids_max' => 57])
            ->assertSessionHas('success');
        $category = $competition->weightCategories()->firstOrFail();

        $this->actingAs($this->admin)->delete("/admin/categories/weight/{$category->id}")->assertSessionHas('success');
        $this->assertModelMissing($category);
    }
}
