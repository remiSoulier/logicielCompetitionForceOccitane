<?php

namespace Tests\Feature;

use App\Models\Athlete;
use App\Models\Competition;
use App\Services\AttemptService;
use App\Services\RefereeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Public screens of an IPF competition: room screen, OBS banner, loaders
 * and warm-up room, fed by /api/competition/ipf.
 */
class IpfScreensTest extends TestCase
{
    use RefreshDatabase;

    private Competition $competition;

    private AttemptService $engine;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();
        $this->engine = app(AttemptService::class);
        $this->competition = Competition::factory()->create(['format' => 'force_3', 'statut' => 'en_cours', 'nombre_arbitres' => 3, 'date' => '2027-03-14'])->fresh();
        session(['current_competition_id' => $this->competition->id]);

        foreach ([['Léa', 'Garcia', 1, 100], ['Inès', 'Martin', 2, 110], ['Zoé', 'Petit', 3, 120]] as [$prenom, $nom, $lot, $squat]) {
            $athlete = Athlete::factory()->create([
                'competition_id' => $this->competition->id, 'prenom' => $prenom, 'nom' => $nom, 'sexe' => 'F', 'poids' => 60,
                'bar_id' => null, 'numero_tirage' => $lot, 'statut' => 'a_venir',
                'hauteur_rack_squat' => '11', 'hauteur_securites_squat' => '8',
            ]);
            foreach (['squat' => $squat, 'bench' => 60, 'deadlift' => 130] as $lift => $charge) {
                $athlete->attempts()->create(['mouvement' => $lift, 'numero' => 1, 'charge' => $charge]);
            }
        }
        $this->engine->prepare($this->competition);
    }

    public function test_the_screens_switch_to_their_ipf_version(): void
    {
        $this->followingRedirects()->get('/live')->assertOk()->assertSee('ipf-salle-root');
        $this->followingRedirects()->get('/ecran/preparation')->assertOk()->assertSee('ipf-salle-root');
        $this->followingRedirects()->get('/ecran/passage')->assertOk()->assertSee('ipf-bandeau-root');
        $this->followingRedirects()->get('/chargeurs')->assertOk()->assertSee('ipf-chargeurs-root');
        $this->followingRedirects()->get('/chauffe')->assertOk()->assertSee('ipf-chauffe-root');

        $this->competition->update(['format' => 'max_reps']);
        $this->followingRedirects()->get('/live')->assertOk()->assertDontSee('ipf-salle-root')->assertSee('live-root');
        $this->getJson('/api/competition/ipf')->assertOk()->assertJsonPath('ipf', false);
    }

    public function test_the_public_state_gives_the_platform_the_next_attempts_and_the_clock(): void
    {
        $first = $this->engine->next($this->competition->fresh());
        $this->engine->start($first);

        $this->getJson('/api/competition/ipf')
            ->assertOk()
            ->assertJsonPath('ipf', true)
            ->assertJsonPath('en_cours.nom', 'Garcia')
            // No safeties at the squat: the rack height only.
            ->assertJsonPath('en_cours.rack', ['hauteur' => '11', 'securites' => null])
            ->assertJsonPath('en_cours.chargement.possible', true)
            ->assertJsonPath('prochain.nom', 'Martin')
            ->assertJsonPath('suivants.0.nom', 'Petit')
            ->assertJsonPath('prochainGroupe', null) // no group: « Reprise de la compétition »
            ->assertJsonPath('lifts', ['squat', 'bench', 'deadlift'])
            ->assertJsonStructure(['horloge_fin', 'serveurMaintenant', 'feuille' => [['lot', 'essais', 'total', 'sans_total']]]);
    }

    public function test_the_lights_and_cards_of_the_last_decision_are_public(): void
    {
        $referees = app(RefereeService::class);
        $first = $this->engine->next($this->competition->fresh());
        $this->engine->start($first);
        $referees->vote($this->competition->fresh(), 'gauche', true);
        $referees->vote($this->competition->fresh(), 'centre', false, ['rouge']);
        $referees->vote($this->competition->fresh(), 'droit', true);

        $this->getJson('/api/competition/ipf')
            ->assertJsonPath('en_cours', null)
            ->assertJsonPath('dernier.statut', 'valide')
            ->assertJsonPath('dernier.lumieres.1.cartons', ['rouge'])
            ->assertJsonPath('dernier.decide_par', 'arbitres')
            ->assertJsonStructure(['dernier' => ['decide_le']]);
    }

    public function test_provisional_totals_and_bomb_out_on_the_flight_sheet(): void
    {
        // Squat: Léa good every time, Inès fails all three.
        while (($next = $this->engine->next($this->competition->fresh())) && $next->mouvement === 'squat') {
            $this->engine->start($next);
            $this->engine->decide($next, $next->athlete->nom !== 'Martin');
        }

        $sheet = collect($this->getJson('/api/competition/ipf')->json('feuille'))->keyBy('nom');

        $this->assertSame(105.0, (float) $sheet['Garcia']['total']); // 100, 102.5, 105
        $this->assertFalse($sheet['Garcia']['sans_total']);
        $this->assertNull($sheet['Martin']['total']);
        $this->assertTrue($sheet['Martin']['sans_total']);
        $this->assertSame('bench', $this->getJson('/api/competition/ipf')->json('mouvement'));
    }
}
