<?php

namespace Tests\Feature;

use App\Models\AccessCode;
use App\Models\Athlete;
use App\Models\Competition;
use App\Models\PassageGroup;
use App\Models\Platform;
use App\Models\User;
use App\Services\AccessCodeService;
use App\Services\AttemptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Platforms (step 5): add, rename and remove them, put each group on one,
 * and see every platform on the dashboard.
 */
class PlatformManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Competition $competition;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();
        $this->admin = User::factory()->create();
        $this->competition = Competition::factory()->create(['user_id' => $this->admin->id, 'statut' => 'en_cours', 'format' => 'force_bench'])->fresh();
        $this->actingAs($this->admin)->post("/admin/competitions/{$this->competition->id}/entrer");
    }

    private function groupWith(string $nom, string $athlete): PassageGroup
    {
        $group = $this->competition->passageGroups()->create(['nom' => $nom, 'ordre' => $this->competition->passageGroups()->count() + 1]);
        $lifter = Athlete::factory()->create([
            'competition_id' => $this->competition->id, 'nom' => $athlete, 'prenom' => 'X', 'sexe' => 'F', 'poids' => 60,
            'bar_id' => null, 'statut' => 'a_venir', 'passage_group_id' => $group->id, 'numero_tirage' => $group->ordre,
        ]);
        $lifter->attempts()->create(['mouvement' => 'bench', 'numero' => 1, 'charge' => 80]);

        return $group;
    }

    public function test_the_organiser_adds_renames_and_assigns_platforms(): void
    {
        $groupA = $this->groupWith('A', 'Ana');
        $groupB = $this->groupWith('B', 'Bea');

        $this->actingAs($this->admin)->get('/admin/ordre-passage')->assertOk()->assertSee('Ajouter un plateau')->assertDontSee('name="plateau_id"', false);
        $this->actingAs($this->admin)->post('/admin/plateaux')->assertSessionHas('success');
        $second = Platform::where('competition_id', $this->competition->id)->where('ordre', 2)->firstOrFail();
        $this->assertSame('Plateau 2', $second->nom);

        $this->actingAs($this->admin)->put("/admin/plateaux/{$second->id}", ['nom' => 'Plateau Est'])->assertSessionHas('success');
        $this->assertSame('Plateau Est', $second->fresh()->nom);

        // Group B on Plateau Est: its régie and screens now run it.
        $this->actingAs($this->admin)->get('/admin/ordre-passage')->assertSee('name="plateau_id"', false)->assertSee('Plateau Est');
        $this->actingAs($this->admin)->put("/admin/ordre-passage/groupes/{$groupB->id}/plateau", ['plateau_id' => $second->id])->assertSessionHas('success');
        $this->assertSame($second->id, $groupB->fresh()->plateau_id);
        app(AttemptService::class)->prepare($this->competition);
        $this->getJson("/c/{$this->competition->code_public}/p/2/api/ipf")->assertJsonPath('prochain.nom', 'Bea');

        // Back on the first platform: no platform recorded (the first by default).
        $this->actingAs($this->admin)->put("/admin/ordre-passage/groupes/{$groupB->id}/plateau", ['plateau_id' => $this->competition->platform()->id]);
        $this->assertNull($groupB->fresh()->plateau_id);
        $this->actingAs($this->admin)->put("/admin/ordre-passage/groupes/{$groupA->id}/plateau", ['plateau_id' => 999])->assertSessionHas('error');
    }

    public function test_a_platform_in_use_is_kept(): void
    {
        $group = $this->groupWith('B', 'Bea');
        $second = $this->competition->plateaux()->create(['nom' => 'Plateau 2', 'ordre' => 2]);
        $group->update(['plateau_id' => $second->id]);
        app(AttemptService::class)->prepare($this->competition);
        app(AttemptService::class)->start(app(AttemptService::class)->next($this->competition, $second));

        $this->actingAs($this->admin)->delete("/admin/plateaux/{$this->competition->platform()->id}")->assertSessionHas('error', 'Le premier plateau ne se supprime pas.');
        $this->actingAs($this->admin)->delete("/admin/plateaux/{$second->id}")->assertSessionHas('error', fn ($m) => str_contains($m, 'passage en cours'));
        $this->actingAs($this->admin)->put("/admin/ordre-passage/groupes/{$group->id}/plateau", ['plateau_id' => $this->competition->platform()->id])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'est sur le plateau'));
        $this->assertSame($second->id, $group->fresh()->plateau_id);
    }

    public function test_removing_a_platform_brings_its_groups_back_and_disconnects_its_codes(): void
    {
        $group = $this->groupWith('B', 'Bea');
        $second = $this->competition->plateaux()->create(['nom' => 'Plateau 2', 'ordre' => 2]);
        $group->update(['plateau_id' => $second->id]);
        $code = app(AccessCodeService::class)->generate($this->competition, AccessCode::ROLE_REGIE, null, $this->admin, $second);

        $this->actingAs($this->admin)->delete("/admin/plateaux/{$second->id}")->assertSessionHas('success');

        $this->assertNull(Platform::find($second->id));
        $this->assertNull($group->fresh()->plateau_id);
        $this->assertNotNull($code->fresh()->revoque_le);
    }

    public function test_the_dashboard_shows_every_platform(): void
    {
        $groupB = $this->groupWith('B', 'Bea');
        $this->groupWith('A', 'Ana');
        $this->actingAs($this->admin)->get('/admin')->assertDontSee('Plateau 2');

        $second = $this->competition->plateaux()->create(['nom' => 'Plateau 2', 'ordre' => 2]);
        $groupB->update(['plateau_id' => $second->id]);
        app(AttemptService::class)->prepare($this->competition);
        app(AttemptService::class)->start(app(AttemptService::class)->next($this->competition, $second));

        $this->actingAs($this->admin)->get('/admin')->assertOk()
            ->assertSee('Plateau 2')
            ->assertSeeInOrder(['Plateau 1', 'Prochain', 'X Ana', 'Plateau 2', 'En cours', 'X Bea · Développé couché 1'])
            ->assertSee("/c/{$this->competition->code_public}/p/2/live");
    }

    public function test_another_organisers_platform_is_out_of_reach(): void
    {
        $other = User::factory()->create();
        $platform = $this->competition->plateaux()->create(['nom' => 'Plateau 2', 'ordre' => 2]);

        $this->actingAs($other)->put("/admin/plateaux/{$platform->id}", ['nom' => 'Pris'])->assertNotFound();
        $this->assertSame('Plateau 2', $platform->fresh()->nom);
    }
}
