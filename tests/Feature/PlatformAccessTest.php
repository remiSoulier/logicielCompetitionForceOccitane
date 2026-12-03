<?php

namespace Tests\Feature;

use App\Models\AccessCode;
use App\Models\Athlete;
use App\Models\Attempt;
use App\Models\Competition;
use App\Models\Platform;
use App\Models\User;
use App\Services\AccessCodeService;
use App\Services\AttemptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Platforms (step 3): the régie, the referees and the jury of each
 * platform. A code opens its platform; the organiser switches with tabs.
 */
class PlatformAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Competition $competition;

    private Platform $first;

    private Platform $second;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();
        $this->admin = User::factory()->create();
    }

    /** Group A on Plateau 1 (Ana), group B on Plateau 2 (Bea, Cid); one attempt each. */
    private function twoPlatforms(string $format = 'force_bench'): void
    {
        $this->competition = Competition::factory()->create(['user_id' => $this->admin->id, 'statut' => 'en_cours', 'format' => $format, 'nombre_arbitres' => 1])->fresh();
        $this->first = $this->competition->platform();
        $this->second = $this->competition->plateaux()->create(['nom' => 'Plateau 2', 'ordre' => 2]);
        $groupA = $this->competition->passageGroups()->create(['nom' => 'A', 'ordre' => 1, 'plateau_id' => $this->first->id]);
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

    private function attemptOf(string $nom): Attempt
    {
        return Attempt::whereHas('athlete', fn ($q) => $q->where('nom', $nom))->firstOrFail();
    }

    /** A device connected with a code of this role on this platform. */
    private function asCode(string $role, Platform $platform, ?string $post = null): static
    {
        $code = app(AccessCodeService::class)->generate($this->competition, $role, $post, null, $platform);
        $code->update(['utilise_le' => now()]);
        auth()->logout();
        $this->flushSession();

        return $this->withSession([AccessCodeService::SESSION_KEY => $code->id]);
    }

    public function test_the_organiser_switches_platform_with_tabs(): void
    {
        $this->twoPlatforms();
        $this->actingAs($this->admin)->post("/admin/competitions/{$this->competition->id}/entrer");

        $this->actingAs($this->admin)->get('/regie')->assertOk()->assertSee('Plateau 2')->assertSee('name="plateau" content="'.$this->first->id.'"', false);
        $this->actingAs($this->admin)->getJson('/api/regie/ipf/etat')->assertJsonPath('vague', 'A');

        // Plateau 2 chosen: kept for the next requests of the organiser.
        $this->actingAs($this->admin)->get('/regie?plateau='.$this->second->id)->assertOk()->assertSee('name="plateau" content="'.$this->second->id.'"', false);
        $this->actingAs($this->admin)->getJson('/api/regie/ipf/etat')->assertJsonPath('vague', 'B')->assertJsonPath('prochain.nom', 'Bea');
        $this->actingAs($this->admin)->getJson('/api/regie/ipf/etat?plateau='.$this->first->id)->assertJsonPath('prochain.nom', 'Ana');
    }

    public function test_a_regie_code_runs_its_platform_only(): void
    {
        $this->twoPlatforms();

        $this->asCode(AccessCode::ROLE_REGIE, $this->second);
        $this->get('/regie')->assertOk()->assertDontSee('aria-label="Plateaux"', false)->assertSee('Plateau 2');
        $this->getJson('/api/regie/ipf/etat?plateau='.$this->first->id)->assertJsonPath('prochain.nom', 'Bea'); // the code wins
        $this->postJson("/api/regie/ipf/essais/{$this->attemptOf('Ana')->id}/lancer")->assertForbidden();
        $this->postJson("/api/regie/ipf/essais/{$this->attemptOf('Bea')->id}/lancer")->assertOk()->assertJsonPath('en_cours.nom', 'Bea');
        $this->postJson("/api/regie/ipf/essais/{$this->attemptOf('Bea')->id}/decision", ['valide' => true])->assertOk();

        // Its break is Plateau 2's.
        $this->postJson('/pause/gestion', ['action' => 'demarrer', 'minutes' => 5])->assertOk();
        $this->assertTrue($this->second->fresh()->hasPause());
        $this->assertFalse($this->first->fresh()->hasPause());
    }

    public function test_referees_and_jury_of_each_platform(): void
    {
        $this->twoPlatforms();
        $engine = app(AttemptService::class);
        $engine->start($this->attemptOf('Ana'));
        $engine->start($this->attemptOf('Bea'));

        // The central referee of each platform holds their own position.
        $this->asCode(AccessCode::ROLE_ARBITRE, $this->first, 'centre')->postJson('/api/arbitre/poste', ['poste' => 'centre', 'appareil' => 'tablette-1'])->assertOk();
        $this->asCode(AccessCode::ROLE_ARBITRE, $this->second, 'centre')->postJson('/api/arbitre/poste', ['poste' => 'centre', 'appareil' => 'tablette-2'])->assertOk();
        $this->getJson('/api/arbitre/etat?appareil=tablette-2&poste=centre')->assertJsonPath('essai.nom_complet', 'X Bea')->assertJsonPath('plateau.nom', 'Plateau 2');
        $this->postJson('/api/arbitre/vote', ['poste' => 'centre', 'appareil' => 'tablette-2', 'blanche' => false, 'cartons' => ['rouge']])->assertOk();

        $this->assertSame('refuse', $this->attemptOf('Bea')->statut);
        $this->assertSame('en_cours', $this->attemptOf('Ana')->statut);

        // The jury of Plateau 2 sees and corrects Plateau 2 only.
        $this->asCode(AccessCode::ROLE_JURY, $this->second)->getJson('/api/jury/etat')
            ->assertJsonPath('plateau.nom', 'Plateau 2')
            ->assertJsonCount(1, 'essais')
            ->assertJsonPath('essais.0.nom', 'Bea');
        $this->postJson("/api/jury/essais/{$this->attemptOf('Bea')->id}/correction", ['valide' => true])->assertOk();
        $engine->decide($this->attemptOf('Ana'), true);
        $this->postJson("/api/jury/essais/{$this->attemptOf('Ana')->id}/correction", ['valide' => false])->assertForbidden();
    }

    public function test_max_reps_regie_of_a_platform(): void
    {
        $this->twoPlatforms('max_reps');

        $this->asCode(AccessCode::ROLE_REGIE, $this->second);
        $this->getJson('/api/competition/live')->assertJsonPath('nextAthlete.nom', 'Bea');
        $this->postJson('/api/regie/passage/start', ['athlete_id' => Athlete::where('nom', 'Ana')->value('id')])->assertForbidden();
        $this->postJson('/api/regie/passage/start', ['athlete_id' => Athlete::where('nom', 'Bea')->value('id')])->assertOk();
        $this->assertSame(Athlete::where('nom', 'Bea')->value('id'), $this->second->fresh()->athlete_en_cours_id);
    }

    public function test_codes_are_made_for_a_platform(): void
    {
        $this->twoPlatforms();
        $this->actingAs($this->admin)->post("/admin/competitions/{$this->competition->id}/entrer");

        $this->actingAs($this->admin)->get('/admin/acces')->assertSee('name="plateau_id"', false);
        $this->actingAs($this->admin)->post('/admin/acces', ['role' => 'jury', 'nombre' => 1, 'plateau_id' => $this->second->id])->assertSessionHas('success');
        $this->actingAs($this->admin)->post('/admin/acces', ['role' => 'arbitres', 'plateau_id' => $this->second->id])->assertSessionHas('success');
        $this->assertSame([$this->second->id, $this->second->id], AccessCode::pluck('plateau_id')->all());
        $this->actingAs($this->admin)->get('/admin/acces')->assertSee('Jury · Plateau 2');

        // « Remplacer » keeps the platform; another competition's platform is refused.
        $replaced = app(AccessCodeService::class)->replace(AccessCode::first(), $this->admin);
        $this->assertSame($this->second->id, $replaced->plateau_id);
        $other = Competition::factory()->create(['user_id' => $this->admin->id])->platform();
        $this->actingAs($this->admin)->post('/admin/acces', ['role' => 'regie', 'plateau_id' => $other->id])->assertSessionHas('error');
    }
}
