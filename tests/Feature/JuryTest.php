<?php

namespace Tests\Feature;

use App\Models\AccessCode;
use App\Models\Athlete;
use App\Models\Attempt;
use App\Models\Competition;
use App\Models\User;
use App\Services\AttemptService;
use App\Services\RefereeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * The jury page (IPF): attempts with lights and cards, corrections and
 * attempts to redo with their history; a « Jury » code or an organiser.
 */
class JuryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Competition $competition;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();
        $this->admin = User::factory()->create(['name' => 'Chef de plateau']);
        $this->competition = Competition::factory()->create(['user_id' => $this->admin->id, 'format' => 'force_3', 'statut' => 'en_cours', 'nombre_arbitres' => 3])->fresh();
        $this->actingAs($this->admin)->post("/admin/competitions/{$this->competition->id}/entrer");

        foreach ([['Zoé', 1, 120], ['Yann', 2, 150]] as [$nom, $lot, $squat]) {
            $athlete = Athlete::factory()->create([
                'competition_id' => $this->competition->id, 'nom' => $nom, 'prenom' => 'X', 'sexe' => 'M', 'poids' => 90,
                'bar_id' => null, 'numero_tirage' => $lot, 'statut' => 'a_venir',
            ]);
            $athlete->attempts()->create(['mouvement' => 'squat', 'numero' => 1, 'charge' => $squat]);
        }
        app(AttemptService::class)->prepare($this->competition);
    }

    /** First attempt judged by the three referees: two whites, one red with a card. */
    private function judgeFirst(): Attempt
    {
        $engine = app(AttemptService::class);
        $attempt = $engine->next($this->competition->fresh());
        $engine->start($attempt);
        $referees = app(RefereeService::class);
        $referees->vote($this->competition->fresh(), 'gauche', true);
        $referees->vote($this->competition->fresh(), 'centre', false, ['rouge']);
        $referees->vote($this->competition->fresh(), 'droit', true);

        return $attempt->fresh();
    }

    public function test_the_jury_sees_every_attempt_with_lights_and_cards(): void
    {
        $attempt = $this->judgeFirst();

        $this->actingAs($this->admin)->get('/jury')->assertOk()->assertSee('jury-root', false);
        $this->actingAs($this->admin)->getJson('/api/jury/etat')
            ->assertOk()
            ->assertJsonPath('essais.0.id', $attempt->id)
            ->assertJsonPath('essais.0.statut', 'valide')
            ->assertJsonPath('essais.0.decide_par', 'arbitres')
            ->assertJsonPath('essais.0.lumieres.1.cartons', ['rouge'])
            ->assertJsonPath('en_cours', null);
    }

    public function test_a_jury_code_corrects_and_the_history_says_who(): void
    {
        $attempt = $this->judgeFirst();
        auth()->logout();

        $this->asRegie($this->competition, AccessCode::ROLE_JURY)->get('/regie')->assertRedirect('/jury');
        $this->get('/jury')->assertOk();
        $this->postJson("/api/jury/essais/{$attempt->id}/correction", ['valide' => false])
            ->assertOk()
            ->assertJsonPath('essais.0.statut', 'refuse')
            ->assertJsonPath('historique.0.texte', 'Décision corrigée : valide → refusé')
            ->assertJsonPath('historique.0.par', 'Code jury');

        // The organiser's own decisions carry their name.
        $this->flushSession();
        $this->actingAs($this->admin)->post("/admin/competitions/{$this->competition->id}/entrer");
        $history = $this->actingAs($this->admin)->postJson("/api/jury/essais/{$attempt->id}/refaire", ['motif' => 'arbitrage'])
            ->assertOk()->json('historique');
        $redo = collect($history)->firstWhere('par', 'Chef de plateau');
        $this->assertStringStartsWith("Essai à refaire (Erreur d'arbitrage (jury)) : refusé annulé, 120 kg", $redo['texte']);
        $this->assertCount(2, $history);
    }

    public function test_the_regie_no_longer_corrects(): void
    {
        $attempt = $this->judgeFirst();
        auth()->logout();

        $this->asRegie($this->competition)->postJson("/api/regie/ipf/essais/{$attempt->id}/correction", ['valide' => false])->assertNotFound();
        $this->postJson("/api/jury/essais/{$attempt->id}/correction", ['valide' => false])->assertForbidden();
        $this->get('/jury')->assertRedirect('/regie');
        $this->get('/regie')->assertOk()->assertDontSee('Corriger en');
    }

    public function test_the_organiser_creates_a_jury_code(): void
    {
        $this->actingAs($this->admin)->get('/admin/acces')->assertSee('Jury (corrections, essais à refaire)');
        $this->actingAs($this->admin)->post('/admin/acces', ['role' => 'jury', 'nombre' => 1])->assertSessionHas('success');
        $code = AccessCode::where('role', 'jury')->firstOrFail();
        $this->assertSame('Jury', $code->label());

        auth()->logout();
        $this->flushSession();
        $this->post('/acces', ['code' => $code->code])->assertRedirect('/jury');
    }
}
