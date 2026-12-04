<?php

namespace Tests\Feature;

use App\Models\Athlete;
use App\Models\Attempt;
use App\Models\Competition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * IPF competitions can be prepared: athletes without a bar, then the
 * weigh-in with the lot number, the first attempts and the rack settings.
 */
class IpfWeighInTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();
        $this->admin = User::factory()->create();
    }

    private function competition(string $format = 'force_3'): Competition
    {
        $competition = Competition::factory()->create(['format' => $format, 'date' => '2027-03-14'])->fresh();
        $competition->weightCategories()->create(['sexe' => 'M', 'nom' => '-93 kg', 'poids_min' => 83.01, 'poids_max' => 93, 'ordre' => 0]);
        $competition->ageCategories()->create(['nom' => 'Senior', 'age_min' => 24, 'age_max' => 39, 'ordre' => 0]);
        session(['current_competition_id' => $competition->id]);

        return $competition;
    }

    private function athlete(Competition $competition, array $attributes = []): Athlete
    {
        return Athlete::factory()->create(array_merge([
            'competition_id' => $competition->id, 'sexe' => 'M', 'date_naissance' => '1995-04-15',
            'poids' => null, 'bar_id' => null, 'statut' => 'a_venir',
        ], $attributes));
    }

    private function weighIn(Athlete $athlete, array $data)
    {
        return $this->actingAs($this->admin)->patchJson("/admin/pesee/{$athlete->id}", $data);
    }

    public function test_an_ipf_competition_can_be_created_and_started(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/competitions', ['nom' => 'Open IPF', 'date' => '2027-03-14', 'format' => 'force_3', 'mouvement' => 'libre'])
            ->assertSessionHasNoErrors();

        $competition = Competition::where('nom', 'Open IPF')->firstOrFail();
        $this->assertSame(['squat', 'bench', 'deadlift'], $competition->lifts());
        $this->assertSame('bench', $competition->mouvement);
        $this->assertSame('Squat, Développé couché, Soulevé de terre', $competition->mouvementLabel());
        $this->assertTrue($competition->usesRack());
        $this->assertFalse($competition->usesBars());

        $this->actingAs($this->admin)->post("/admin/competitions/{$competition->id}/start")->assertSessionHas('success');
        $this->assertTrue($competition->fresh()->isEnCours());
    }

    public function test_an_ipf_athlete_is_registered_without_a_bar(): void
    {
        $this->competition();

        $this->actingAs($this->admin)->get('/admin/athletes/create')->assertOk()
            ->assertDontSee('Barre choisie')->assertSee('Rack squat')->assertSee('Sécurités bench');

        $this->actingAs($this->admin)
            ->post('/admin/athletes', ['prenom' => 'Léa', 'nom' => 'Roux', 'sexe' => 'M', 'date_naissance' => '1995-04-15', 'hauteur_rack_squat' => '11'])
            ->assertSessionHasNoErrors();

        $athlete = Athlete::where('nom', 'Roux')->firstOrFail();
        $this->assertNull($athlete->bar_id);
        $this->assertSame('11', $athlete->hauteur_rack_squat);
    }

    public function test_the_weigh_in_page_asks_for_the_ipf_data(): void
    {
        $competition = $this->competition();
        $this->athlete($competition);

        $this->actingAs($this->admin)->get('/admin/pesee')->assertOk()
            ->assertSee('Lot')
            ->assertSee('1re barre squat')->assertSee('1re barre bench')->assertSee('1re barre terre')
            ->assertDontSee('Rack squat')
            ->assertSee('Tirer au sort');
        $this->actingAs($this->admin)->get('/admin/racks')->assertOk()->assertSee('Rack squat')->assertSee('Sécurités bench')->assertDontSee('Tirer au sort');
    }

    public function test_a_complete_ipf_weigh_in(): void
    {
        $competition = $this->competition();
        $athlete = $this->athlete($competition);

        $this->weighIn($athlete, [
            'poids' => 91.3, 'numero_tirage' => 7,
            'premiere_squat' => 200, 'premiere_bench' => 132.5, 'premiere_deadlift' => 240,
        ])
            ->assertOk()
            ->assertJsonPath('weight_category', 'Hommes -93 kg')
            ->assertJsonPath('premieres.bench', 132.5)
            ->assertJsonPath('complete', true)          // weighed in
            ->assertJsonPath('racks_complete', false);  // racks set apart

        $this->weighIn($athlete, ['hauteur_rack_squat' => '12', 'hauteur_rack' => '5', 'hauteur_securites' => '3'])
            ->assertOk()
            ->assertJsonPath('racks_complete', true);

        $athlete->refresh();
        $this->assertSame(7, $athlete->numero_tirage);
        $this->assertSame(['squat' => 200.0, 'bench' => 132.5, 'deadlift' => 240.0], $athlete->openers());
        $this->assertSame(3, Attempt::where('athlete_id', $athlete->id)->where('numero', 1)->count());
    }

    public function test_a_first_attempt_must_be_a_multiple_of_2_5_kg_above_the_bar(): void
    {
        $competition = $this->competition();
        $athlete = $this->athlete($competition);

        $this->weighIn($athlete, ['poids' => 90, 'premiere_squat' => 201])
            ->assertUnprocessable()->assertJsonValidationErrors('premiere');

        $this->weighIn($athlete, ['premiere_bench' => 20])
            ->assertUnprocessable()->assertJsonValidationErrors('premiere');

        // Nothing of the rejected save is kept.
        $this->assertNull($athlete->fresh()->poids);
        $this->assertSame(0, Attempt::count());
    }

    public function test_a_first_attempt_can_be_cleared(): void
    {
        $competition = $this->competition('force_bench');
        $athlete = $this->athlete($competition);

        $this->weighIn($athlete, ['premiere_bench' => 100])->assertOk();
        $this->weighIn($athlete, ['premiere_bench' => null])->assertOk()->assertJsonPath('premieres.bench', null);
    }

    public function test_two_athletes_cannot_share_a_lot_number(): void
    {
        $competition = $this->competition();
        $this->athlete($competition, ['numero_tirage' => 3]);
        $other = $this->athlete($competition);

        $this->weighIn($other, ['numero_tirage' => 3])->assertUnprocessable()->assertJsonValidationErrors('numero_tirage');
    }

    public function test_bench_only_asks_for_the_bench_press_only(): void
    {
        $competition = $this->competition('force_bench');
        $athlete = $this->athlete($competition);

        $this->actingAs($this->admin)->get('/admin/pesee')->assertOk()
            ->assertSee('1re barre bench')->assertDontSee('1re barre squat')->assertDontSee('Rack squat');

        $this->weighIn($athlete, ['poids' => 90, 'numero_tirage' => 1, 'premiere_bench' => 140, 'hauteur_rack' => '5', 'hauteur_securites' => '3'])
            ->assertOk()->assertJsonPath('complete', true);

        // Not a lift of this competition: ignored by the validation.
        $this->weighIn($athlete, ['premiere_squat' => 200])->assertOk();
        $this->assertSame(1, Attempt::count());
    }

    public function test_the_draw_gives_a_free_number_to_every_athlete_without_one(): void
    {
        $competition = $this->competition();
        $this->athlete($competition, ['numero_tirage' => 2]);
        foreach (range(1, 4) as $i) {
            $this->athlete($competition);
        }
        $this->athlete($competition, ['statut' => 'forfait']);

        $this->actingAs($this->admin)->post('/admin/pesee/tirage')->assertSessionHas('success');

        $numbers = $competition->athletes()->where('statut', '!=', 'forfait')->pluck('numero_tirage')->sort()->values()->all();
        $this->assertSame([1, 2, 3, 4, 5], $numbers);
        $this->assertNull($competition->athletes()->where('statut', 'forfait')->value('numero_tirage'));
    }

    public function test_registrations_import_without_a_bar_column(): void
    {
        $this->competition();
        $csv = "\"Référence\";\"Prénom\";\"Nom\";\"Statut\";\"date_naissance (valeur)\";\"sexe (valeur)\"\r\n"
            ."\"ref-1\";\"Paul\";\"Petit\";\"CONFIRMED\";\"1995-04-15\";\"h\"\r\n";

        $preview = $this->actingAs($this->admin)
            ->post('/admin/athletes/import/apercu', ['fichier' => UploadedFile::fake()->createWithContent('participants.csv', $csv)])
            ->assertOk();
        $this->actingAs($this->admin)->post('/admin/athletes/import', ['contenu' => $preview->viewData('contenu')])->assertSessionHas('success');

        $this->assertNull(Athlete::where('nom', 'Petit')->firstOrFail()->bar_id);
    }
}
