<?php

namespace Tests\Feature;

use App\Events\RepetitionUpdated;
use App\Models\Athlete;
use App\Models\Competition;
use App\Models\Platform;
use App\Models\User;
use App\Services\AttemptService;
use App\Services\PassageService;
use App\Services\PauseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Platforms (step 4): every platform has its screens (/c/{code}/p/{n}/…);
 * the first one keeps /c/{code}/…; the ranking stays shared.
 */
class PlatformScreensTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Competition $competition;

    private Platform $second;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();
        $this->admin = User::factory()->create();
    }

    private function twoPlatforms(string $format = 'force_bench'): void
    {
        $this->competition = Competition::factory()->create(['user_id' => $this->admin->id, 'statut' => 'en_cours', 'format' => $format])->fresh();
        $first = $this->competition->platform();
        $this->second = $this->competition->plateaux()->create(['nom' => 'Plateau 2', 'ordre' => 2]);
        $groupA = $this->competition->passageGroups()->create(['nom' => 'A', 'ordre' => 1, 'plateau_id' => $first->id]);
        $groupB = $this->competition->passageGroups()->create(['nom' => 'B', 'ordre' => 2, 'plateau_id' => $this->second->id]);
        foreach ([['Ana', $groupA, 80], ['Bea', $groupB, 90], ['Cid', $groupB, 100]] as $i => [$nom, $group, $charge]) {
            $athlete = Athlete::factory()->create([
                'competition_id' => $this->competition->id, 'nom' => $nom, 'prenom' => 'X', 'sexe' => 'F', 'poids' => 60,
                'numero_tirage' => $i + 1, 'statut' => 'a_venir', 'passage_group_id' => $group->id,
            ] + ($format === 'max_reps' ? [] : ['bar_id' => null]));
            if ($format !== 'max_reps') {
                $athlete->attempts()->create(['mouvement' => 'bench', 'numero' => 1, 'charge' => $charge]);
            }
        }
        if ($format !== 'max_reps') {
            app(AttemptService::class)->prepare($this->competition);
        }
    }

    public function test_each_platform_has_its_screens(): void
    {
        $this->twoPlatforms();
        $code = $this->competition->code_public;

        foreach (['live', 'chargeurs', 'chauffe', 'ecran/passage'] as $screen) {
            $this->get("/c/{$code}/p/2/{$screen}")->assertOk()->assertSee("/c/{$code}/p/2/api/ipf", false);
            $this->get("/c/{$code}/{$screen}")->assertOk()->assertSee("/c/{$code}/api/ipf", false);
        }
        $this->getJson("/c/{$code}/p/2/api/ipf")->assertJsonPath('vague', 'B')->assertJsonPath('prochain.nom', 'Bea');
        $this->getJson("/c/{$code}/api/ipf")->assertJsonPath('vague', 'A')->assertJsonPath('prochain.nom', 'Ana');
        $this->get("/c/{$code}/p/9/live")->assertNotFound();
        $this->get("/c/{$code}/p/2/classement")->assertNotFound(); // the ranking is shared
    }

    public function test_an_unnumbered_screen_stays_on_plateau_1(): void
    {
        $this->twoPlatforms();
        $this->actingAs($this->admin)->post("/admin/competitions/{$this->competition->id}/entrer");

        // The organiser works on Plateau 2 in the régie of this browser…
        $this->actingAs($this->admin)->get('/regie?plateau='.$this->second->id)->assertOk();
        // …the screen /c/{code}/… still shows Plateau 1.
        $this->actingAs($this->admin)->getJson("/c/{$this->competition->code_public}/api/ipf")->assertJsonPath('vague', 'A');
    }

    public function test_max_reps_screens_and_repetitions_of_a_platform(): void
    {
        $this->twoPlatforms('max_reps');
        $code = $this->competition->code_public;

        $this->getJson("/c/{$code}/p/2/api/live")->assertJsonPath('nextAthlete.nom', 'Bea');
        $this->getJson("/c/{$code}/p/2/api/chauffe")->assertJsonPath('attente.0.nom', 'Bea');
        $this->getJson("/c/{$code}/api/live")->assertJsonPath('nextAthlete.nom', 'Ana');

        // A repetition tells its platform: the other platforms' screens ignore it.
        $passage = app(PassageService::class)->start(Athlete::where('nom', 'Bea')->first());
        $this->assertSame($this->second->id, (new RepetitionUpdated($passage))->broadcastWith()['plateau_id']);
        $this->get("/c/{$code}/p/2/live")->assertSee('data-plateau-id="'.$this->second->id.'"', false);
    }

    public function test_devices_page_and_launchers_list_every_platform(): void
    {
        $this->twoPlatforms();
        $this->actingAs($this->admin)->post("/admin/competitions/{$this->competition->id}/entrer");

        $this->actingAs($this->admin)->get('http://192.168.1.32:8000/appareils')
            ->assertSee('Écran salle · Plateau 2')
            ->assertSee("/c/{$this->competition->code_public}/p/2/chargeurs")
            ->assertSee('Passage (bandeau) · Plateau 1');

        $this->artisan('fo:code-ecrans')
            ->expectsOutput("{$this->competition->code_public}\t{$this->competition->nom}")
            ->expectsOutput("plateau\t2\tPlateau 2")
            ->assertSuccessful();
    }

    public function test_each_screen_shows_the_break_of_its_platform(): void
    {
        $this->twoPlatforms();
        $code = $this->competition->code_public;
        app(PauseService::class)->start($this->competition, 10, null, $this->second);

        $this->getJson("/c/{$code}/p/2/api/ipf")->assertJsonPath('competition.pause.statut', 'en_cours');
        $this->getJson("/c/{$code}/api/ipf")->assertJsonPath('competition.pause.statut', 'aucune');
        $this->get("/c/{$code}/p/2/chauffe")->assertSee('id="w-clock"', false)->assertSee('id="w-pause"', false);
    }

    public function test_the_max_reps_warm_up_room_gets_the_break_countdown(): void
    {
        $this->twoPlatforms('max_reps');
        $code = $this->competition->code_public;
        app(PauseService::class)->start($this->competition, 5, null, $this->second);

        $this->getJson("/c/{$code}/p/2/api/chauffe")
            ->assertJsonPath('competition.pause.statut', 'en_cours')
            ->assertJsonPath('prochainGroupe', 'B')
            ->assertJsonStructure(['serveurMaintenant']);
        $this->getJson("/c/{$code}/api/chauffe")->assertJsonPath('competition.pause.statut', 'aucune')->assertJsonPath('prochainGroupe', null);
        $this->get("/c/{$code}/p/2/chauffe")->assertSee('id="cf-pause"', false);
    }
}
