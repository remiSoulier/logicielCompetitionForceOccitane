<?php

namespace Tests\Feature;

use App\Exceptions\DomainActionException;
use App\Models\AccessCode;
use App\Models\Athlete;
use App\Models\Attempt;
use App\Models\Competition;
use App\Models\User;
use App\Services\AccessCodeService;
use App\Services\AttemptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Régie of an IPF competition: state, declarations, bar loaded with its
 * clock, backup decision, declaration deadline and jury correction.
 */
class RegieIpfTest extends TestCase
{
    use RefreshDatabase;

    private Competition $competition;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();
        $this->user = User::factory()->create(['role' => 'regie']);
        $this->competition = Competition::factory()->create(['format' => 'force_3', 'statut' => 'preparation', 'date' => '2027-03-14'])->fresh();
        $weight = $this->competition->weightCategories()->create(['sexe' => 'M', 'nom' => '-93 kg', 'poids_min' => 83.01, 'poids_max' => 93, 'ordre' => 0]);
        $age = $this->competition->ageCategories()->create(['nom' => 'Senior', 'age_min' => 24, 'age_max' => 39, 'ordre' => 0]);
        session(['current_competition_id' => $this->competition->id]);

        foreach ([['Zoé', 2, 120], ['Yann', 1, 150]] as [$nom, $lot, $squat]) {
            $athlete = Athlete::factory()->create([
                'competition_id' => $this->competition->id, 'nom' => $nom, 'prenom' => 'X', 'sexe' => 'M', 'date_naissance' => '1995-04-15',
                'poids' => 90, 'bar_id' => null, 'numero_tirage' => $lot, 'statut' => 'a_venir',
                'weight_category_id' => $weight->id, 'age_category_id' => $age->id,
                'hauteur_rack_squat' => '12', 'hauteur_securites_squat' => '9',
            ]);
            foreach (['squat' => $squat, 'bench' => 80, 'deadlift' => 180] as $lift => $charge) {
                $athlete->attempts()->create(['mouvement' => $lift, 'numero' => 1, 'charge' => $charge]);
            }
        }

        $this->actingAs(User::factory()->create())->post("/admin/competitions/{$this->competition->id}/start")->assertSessionHas('success');
    }

    private function attempt(string $nom, string $lift, int $numero): Attempt
    {
        return Attempt::whereHas('athlete', fn ($q) => $q->where('nom', $nom))
            ->where('mouvement', $lift)->where('numero', $numero)->firstOrFail();
    }

    private function act(Attempt $attempt, string $action, array $data = [])
    {
        return $this->actingAs($this->user)->postJson("/api/regie/ipf/essais/{$attempt->id}/{$action}", $data);
    }

    public function test_the_regie_page_of_an_ipf_competition(): void
    {
        $this->actingAs($this->user)->get('/regie')->assertOk()->assertSee('Feuille de vague')->assertDontSee('regie-start-btn');
        $this->get('/api/regie/ipf/etat')->assertOk();
        auth()->logout();
        $this->getJson('/api/regie/ipf/etat')->assertUnauthorized();
    }

    public function test_the_state_gives_the_round_the_platform_and_the_flight_sheet(): void
    {
        $this->actingAs($this->user)->getJson('/api/regie/ipf/etat')
            ->assertOk()
            ->assertJsonPath('mouvement', 'squat')
            ->assertJsonPath('mouvement_libelle', 'Squat')
            ->assertJsonPath('vague', 'Sans groupe')
            ->assertJsonPath('tour', 1)
            ->assertJsonPath('en_cours', null)
            ->assertJsonPath('prochain.nom', 'Zoé')
            ->assertJsonPath('prochain.charge_effective', 120)
            ->assertJsonPath('prochain.rack.hauteur', '12')
            ->assertJsonPath('ordre.1.nom', 'Yann')
            ->assertJsonPath('feuille.0.lot', 1) // sheet by lot number
            ->assertJsonCount(3, 'feuille.0.essais');
    }

    public function test_bar_loaded_then_backup_decision(): void
    {
        $this->act($this->attempt('Zoé', 'squat', 1), 'lancer')
            ->assertOk()
            ->assertJsonPath('en_cours.nom', 'Zoé');

        $clock = $this->competition->fresh()->horloge_fin;
        $this->assertEqualsWithDelta(now()->addMinute()->getTimestamp(), $clock->getTimestamp(), 2);

        $this->act($this->attempt('Zoé', 'squat', 1), 'decision', ['valide' => true])
            ->assertOk()
            ->assertJsonPath('en_cours', null)
            ->assertJsonPath('horloge_fin', null)
            ->assertJsonPath('dernier.statut', 'valide')
            ->assertJsonPath('prochain.nom', 'Yann');

        // One minute to declare the next attempt.
        $this->assertEqualsWithDelta(now()->addMinute()->getTimestamp(), $this->attempt('Zoé', 'squat', 2)->annonce_avant->getTimestamp(), 2);
    }

    public function test_a_declaration_through_the_regie(): void
    {
        $this->act($this->attempt('Zoé', 'squat', 1), 'lancer');
        $this->act($this->attempt('Zoé', 'squat', 1), 'decision', ['valide' => true]);

        $this->act($this->attempt('Zoé', 'squat', 2), 'annonce', ['charge' => 121])
            ->assertUnprocessable()->assertJsonPath('message', 'La charge doit être un multiple de 2,5 kg.');

        $this->act($this->attempt('Zoé', 'squat', 2), 'annonce', ['charge' => 130])->assertOk();
        $this->assertSame(130.0, (float) $this->attempt('Zoé', 'squat', 2)->charge);
    }

    public function test_after_the_minute_the_default_weight_applies(): void
    {
        $this->act($this->attempt('Zoé', 'squat', 1), 'lancer');
        $this->act($this->attempt('Zoé', 'squat', 1), 'decision', ['valide' => true]);

        $this->travel(61)->seconds();

        $this->act($this->attempt('Zoé', 'squat', 2), 'annonce', ['charge' => 130])
            ->assertUnprocessable()->assertJsonPath('message', "Le délai d'une minute est passé : la charge par défaut (122,5 kg) s'applique.");
    }

    public function test_the_third_deadlift_attempt_can_still_change_after_the_minute(): void
    {
        $engine = app(AttemptService::class);
        while (($next = $engine->next($this->competition->fresh())) && ! ($next->mouvement === 'deadlift' && $next->numero === 3)) {
            $engine->start($next);
            $engine->decide($next, true);
        }

        $this->travel(61)->seconds();
        $third = $this->attempt('Zoé', 'deadlift', 3);
        $this->act($third, 'annonce', ['charge' => 195])->assertOk();
        $this->assertSame(1, $third->fresh()->changements);
    }

    public function test_a_jury_correction_through_the_regie(): void
    {
        $this->act($this->attempt('Zoé', 'squat', 1), 'lancer');
        $this->act($this->attempt('Zoé', 'squat', 1), 'decision', ['valide' => false]);

        $this->act($this->attempt('Zoé', 'squat', 1), 'correction', ['valide' => true])
            ->assertOk()
            ->assertJsonPath('dernier.statut', 'valide')
            ->assertJsonPath('dernier.corrige', true);
    }

    public function test_only_the_next_attempt_can_be_started(): void
    {
        $this->act($this->attempt('Yann', 'squat', 1), 'lancer')->assertUnprocessable();
    }

    public function test_an_attempt_of_another_competition_is_not_found(): void
    {
        $other = Competition::factory()->create(['format' => 'force_bench']);
        $athlete = Athlete::factory()->create(['competition_id' => $other->id, 'bar_id' => null]);
        $attempt = $athlete->attempts()->create(['mouvement' => 'bench', 'numero' => 1, 'charge' => 100]);

        $this->act($attempt, 'lancer')->assertNotFound();
    }

    public function test_max_reps_passages_cannot_start_in_an_ipf_competition(): void
    {
        $athlete = $this->competition->athletes()->first();

        $this->actingAs($this->user)->postJson('/api/regie/passage/start', ['athlete_id' => $athlete->id])
            ->assertUnprocessable()->assertJsonPath('message', 'Compétition IPF : les essais se lancent depuis la régie IPF.');
    }

    public function test_the_table_split_on_two_devices(): void
    {
        auth()->logout();
        $first = $this->competition->fresh()->athletes()->where('nom', 'Zoé')->first();
        $squat = $this->attempt('Zoé', 'squat', 1);

        // Match sheet: its page, declarations, nothing on the platform.
        $this->asRegie($this->competition, 'feuille')->get('/regie')->assertRedirect('/regie/feuille');
        $this->get('/regie/feuille')->assertOk()->assertSee('ipf-sheet', false)->assertDontSee('ipf-start', false)->assertDontSee('Régie complète');
        $this->get('/regie/passage')->assertRedirect('/regie/feuille');
        $this->getJson('/api/regie/ipf/etat')->assertOk();
        $this->postJson("/api/regie/ipf/essais/{$squat->id}/lancer")->assertForbidden();
        $this->postJson('/pause/gestion', ['action' => 'stop'])->assertForbidden();
        $this->postJson('/api/regie/passage/start', ['athlete_id' => $first->id])->assertForbidden();

        // Platform régie: its page, start and decide, no declaration.
        $this->flushSession();
        $this->asRegie($this->competition, 'passage')->get('/regie')->assertRedirect('/regie/passage');
        $this->get('/regie/passage')->assertOk()->assertSee('ipf-start', false)->assertDontSee('id="ipf-sheet"', false);
        $this->get('/regie/feuille')->assertRedirect('/regie/passage');
        $this->postJson("/api/regie/ipf/essais/{$this->attempt('Zoé', 'squat', 2)->id}/annonce", ['charge' => 130])->assertForbidden();
        $this->postJson("/api/regie/ipf/essais/{$squat->id}/lancer")->assertOk();
        $this->postJson("/api/regie/ipf/essais/{$squat->id}/decision", ['valide' => true])->assertOk();

        // Back to the sheet: the next attempt is declared there.
        $this->flushSession();
        $this->asRegie($this->competition, 'feuille')->postJson("/api/regie/ipf/essais/{$this->attempt('Zoé', 'squat', 2)->id}/annonce", ['charge' => 130])->assertOk();
        $this->assertEquals(130, (float) $this->attempt('Zoé', 'squat', 2)->charge);

        // The full régie and the organiser see the three pages.
        $this->flushSession();
        $this->asRegie($this->competition)->get('/regie')->assertOk()->assertSee('Régie complète')->assertSee('ipf-sheet', false)->assertSee('ipf-start', false);
        $this->actingAs($this->user)->get('/regie/feuille')->assertOk()->assertSee('Feuille de match');
    }

    public function test_the_organiser_creates_codes_for_each_half_of_the_table(): void
    {
        $admin = User::factory()->create();
        $this->competition->update(['user_id' => $admin->id]);
        $this->actingAs($admin)->post("/admin/competitions/{$this->competition->id}/entrer");

        $this->actingAs($admin)->get('/admin/acces')->assertSee('Feuille de match (annonces)')->assertSee('Régie passage (plateau)');
        $this->actingAs($admin)->post('/admin/acces', ['role' => 'feuille', 'nombre' => 1])->assertSessionHas('success');
        $this->actingAs($admin)->post('/admin/acces', ['role' => 'passage', 'nombre' => 2])->assertSessionHas('success');
        $this->assertSame(['feuille', 'passage', 'passage'], AccessCode::orderBy('id')->pluck('role')->all());

        // Typing a sheet code opens the sheet.
        $code = AccessCode::where('role', 'feuille')->first();
        auth()->logout();
        $this->flushSession();
        $this->post('/acces', ['code' => $code->code])->assertRedirect('/regie/feuille');
    }

    public function test_max_reps_has_no_split_table(): void
    {
        $other = Competition::factory()->create(['format' => 'max_reps']);
        $this->expectException(DomainActionException::class);
        app(AccessCodeService::class)->generate($other, 'feuille', null, null);
    }
}
