<?php

namespace Tests\Feature;

use App\Models\Athlete;
use App\Models\Attempt;
use App\Models\Competition;
use App\Models\User;
use App\Services\AttemptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Referees on tablets: access by QR code, one device per position, white or
 * red light with IPF cards, decision once every referee has voted (1, 2 or 3
 * referees), lights revealed together.
 */
class RefereeTest extends TestCase
{
    use RefreshDatabase;

    private Competition $competition;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();
    }

    /** IPF competition with one athlete whose first squat is on the platform. */
    private function onPlatform(int $referees = 3): Attempt
    {
        $this->competition = Competition::factory()->create([
            'format' => 'force_bench', 'statut' => 'en_cours', 'nombre_arbitres' => $referees, 'date' => '2027-03-14',
        ])->fresh();
        session(['current_competition_id' => $this->competition->id]);

        $athlete = Athlete::factory()->create([
            'competition_id' => $this->competition->id, 'nom' => 'Garcia', 'prenom' => 'Léa', 'sexe' => 'F',
            'poids' => 60, 'bar_id' => null, 'numero_tirage' => 1, 'statut' => 'a_venir',
        ]);
        $athlete->attempts()->create(['mouvement' => 'bench', 'numero' => 1, 'charge' => 60]);

        $engine = app(AttemptService::class);
        $engine->prepare($this->competition);
        $attempt = $engine->next($this->competition->fresh());
        $engine->start($attempt);

        return $attempt->fresh();
    }

    /** A device that scanned the referees' QR code. */
    private function referee(): static
    {
        return $this->withSession(['arbitre_competition' => $this->competition->id, 'current_competition_id' => $this->competition->id]);
    }

    private function claim(string $post, string $device = 'tablette-1', bool $force = false)
    {
        return $this->referee()->postJson('/api/arbitre/poste', ['poste' => $post, 'appareil' => $device, 'forcer' => $force]);
    }

    private function vote(string $post, bool $white, array $cards = [], string $device = 'tablette-1')
    {
        return $this->referee()->postJson('/api/arbitre/vote', ['poste' => $post, 'appareil' => $device, 'blanche' => $white, 'cartons' => $cards]);
    }

    public function test_the_qr_code_link_opens_the_referee_page_without_an_account(): void
    {
        $this->onPlatform();
        $token = $this->competition->refereeToken();

        $this->get('/arbitre')->assertForbidden()->assertSee('Accès arbitre');
        $this->get('/arbitre/acces/mauvais-jeton')->assertForbidden();

        $this->get("/arbitre/acces/{$token}")->assertRedirect('/arbitre');
        $this->get('/arbitre')->assertOk()->assertSee('Votre poste');
    }

    public function test_the_devices_page_shows_the_referees_qr_code_for_ipf_only(): void
    {
        $this->onPlatform();
        config(['services.reseau_local.adresse' => '192.168.1.10:8000']);

        $this->actingAs(User::factory()->create())->get('/appareils')
            ->assertOk()->assertSee('Arbitres')->assertSee('/arbitre/acces/'.$this->competition->fresh()->jeton_arbitres);
    }

    public function test_one_device_per_position(): void
    {
        $this->onPlatform();

        $this->claim('gauche', 'tablette-1')->assertOk();
        $this->claim('gauche', 'tablette-2')->assertStatus(409)->assertJsonPath('message', 'Ce poste est déjà pris par un autre appareil.');
        $this->claim('gauche', 'tablette-2', force: true)->assertOk();

        // The first tablet lost its position: its vote is refused.
        $this->vote('gauche', true, device: 'tablette-1')->assertStatus(409);
    }

    public function test_three_referees_decide_by_majority_and_the_lights_appear_together(): void
    {
        $attempt = $this->onPlatform(3);
        foreach (['gauche', 'centre', 'droit'] as $post) {
            $this->claim($post, "tablette-{$post}");
        }

        $this->vote('gauche', true, device: 'tablette-gauche')->assertOk();
        $this->vote('centre', false, ['rouge'], 'tablette-centre')->assertOk();

        // Two votes out of three: still on the platform, colours hidden.
        $this->assertSame('en_cours', $attempt->fresh()->statut);
        $this->actingAs(User::factory()->regie()->create())->getJson('/api/regie/ipf/etat')
            ->assertJsonPath('arbitres.votes', ['gauche', 'centre'])
            ->assertJsonPath('en_cours.id', $attempt->id);
        auth()->logout();

        $this->vote('droit', true, device: 'tablette-droit')->assertOk();

        $attempt->refresh();
        $this->assertSame('valide', $attempt->statut);
        $this->assertSame('arbitres', $attempt->decide_par);

        $this->referee()->getJson('/api/arbitre/etat?poste=gauche&appareil=tablette-gauche')
            ->assertOk()
            ->assertJsonPath('essai', null)
            ->assertJsonPath('dernier.statut', 'valide')
            ->assertJsonPath('dernier.lumieres.0', ['poste' => 'gauche', 'blanche' => true, 'cartons' => []])
            ->assertJsonPath('dernier.lumieres.1', ['poste' => 'centre', 'blanche' => false, 'cartons' => ['rouge']]);
    }

    public function test_two_red_lights_out_of_three_is_a_no_lift(): void
    {
        $attempt = $this->onPlatform(3);
        foreach (['gauche', 'centre', 'droit'] as $post) {
            $this->claim($post, "t-{$post}");
        }
        $this->vote('gauche', false, ['bleu', 'jaune'], 't-gauche');
        $this->vote('centre', false, ['rouge'], 't-centre');
        $this->vote('droit', true, device: 't-droit');

        $this->assertSame('refuse', $attempt->fresh()->statut);
    }

    public function test_two_referees_need_two_white_lights(): void
    {
        $attempt = $this->onPlatform(2);
        $this->claim('centre', 't')->assertUnprocessable(); // no centre with 2 referees
        $this->claim('gauche', 't-g');
        $this->claim('droit', 't-d');

        $this->vote('gauche', true, device: 't-g');
        $this->vote('droit', false, ['jaune'], 't-d');

        $this->assertSame('refuse', $attempt->fresh()->statut);
    }

    public function test_a_single_referee_decides_alone(): void
    {
        $attempt = $this->onPlatform(1);
        $this->claim('centre', 't');

        $this->vote('centre', true, device: 't')->assertOk();

        $this->assertSame('valide', $attempt->fresh()->statut);
    }

    public function test_a_red_light_needs_a_card_and_a_vote_can_change_until_all_are_in(): void
    {
        $attempt = $this->onPlatform(3);
        $this->claim('gauche', 't');

        $this->vote('gauche', false, [], 't')->assertUnprocessable()->assertJsonPath('message', 'Choisissez au moins un carton pour une lampe rouge.');
        $this->vote('gauche', false, ['vert'], 't')->assertUnprocessable();

        $this->vote('gauche', false, ['rouge'], 't')->assertOk();
        $this->vote('gauche', true, [], 't')->assertOk();

        $this->assertTrue($attempt->decisions()->where('poste', 'gauche')->value('blanche'));
        $this->referee()->getJson('/api/arbitre/etat?poste=gauche&appareil=t')
            ->assertJsonPath('mon_vote.blanche', true)
            ->assertJsonPath('votes_recus', 1)
            ->assertJsonPath('votes_attendus', 3);
    }

    public function test_no_vote_without_an_attempt_on_the_platform(): void
    {
        $attempt = $this->onPlatform(3);
        app(AttemptService::class)->decide($attempt, true); // decided by the table
        $this->claim('gauche', 't');

        $this->vote('gauche', true, device: 't')->assertUnprocessable()->assertJsonPath('message', "Aucun essai n'est en cours.");
        $this->assertSame('table', $attempt->fresh()->decide_par);
    }

    public function test_the_number_of_referees_is_set_on_the_competition(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/admin/competitions', ['nom' => 'Club', 'date' => '2027-03-14', 'format' => 'force_bench', 'nombre_arbitres' => 1])
            ->assertSessionHasNoErrors();

        $this->assertSame(['centre'], Competition::where('nom', 'Club')->firstOrFail()->refereePosts());
    }
}
