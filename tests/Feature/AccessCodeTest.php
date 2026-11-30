<?php

namespace Tests\Feature;

use App\Models\AccessCode;
use App\Models\Athlete;
use App\Models\Competition;
use App\Models\User;
use App\Services\AccessCodeService;
use App\Services\AttemptService;
use App\Services\RefereeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Single-use access codes: the régie and the referees connect to one
 * competition without an account, and reach nothing else.
 */
class AccessCodeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Competition $competition;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();
        $this->admin = User::factory()->create();
        $this->competition = Competition::factory()->create(['user_id' => $this->admin->id, 'statut' => 'en_cours', 'nom' => 'Challenge du club'])->fresh();
    }

    private function asAdmin(): static
    {
        return $this->actingAs($this->admin)->withSession(['current_competition_id' => $this->competition->id]);
    }

    private function code(string $role = 'regie', ?string $post = null, ?Competition $competition = null): AccessCode
    {
        return app(AccessCodeService::class)->generate($competition ?? $this->competition, $role, $post, $this->admin);
    }

    public function test_the_admin_creates_codes_for_the_regie_and_the_referees(): void
    {
        config(['services.reseau_local.adresse' => '10.0.0.5:8000']);

        $this->asAdmin()->post('/admin/acces', ['role' => 'regie', 'nombre' => 2])->assertSessionHas('success', '2 codes créés.');
        // Referees: IPF only.
        $this->asAdmin()->post('/admin/acces', ['role' => 'arbitres'])->assertSessionHas('error');

        $this->competition->update(['format' => 'force_bench', 'nombre_arbitres' => 3]);
        $this->asAdmin()->post('/admin/acces', ['role' => 'arbitres'])->assertSessionHas('success', '3 codes créés.');

        $codes = AccessCode::where('competition_id', $this->competition->id)->get();
        $this->assertSame(2, $codes->where('role', 'regie')->count());
        $this->assertSame(['centre', 'droit', 'gauche'], $codes->where('role', 'arbitre')->pluck('poste')->sort()->values()->all());
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{6}$/', $codes->first()->code);

        $this->asAdmin()->get('/admin/acces')->assertOk()
            ->assertSee($codes->first()->formatted())
            ->assertSee('Arbitre central')
            ->assertSee('http://10.0.0.5:8000/acces/'.$codes->first()->code);
    }

    public function test_a_code_is_used_once_and_connects_the_regie(): void
    {
        $code = $this->code();

        // Opening the QR code link fills the form but does not use the code.
        $this->get("/acces/{$code->code}")->assertOk()->assertSee($code->code);
        $this->assertNull($code->fresh()->utilise_le);

        // Typed in lower case with a dash: accepted.
        $this->post('/acces', ['code' => strtolower($code->formatted())])->assertRedirect(route('regie.index'));
        $this->assertNotNull($code->fresh()->utilise_le);
        $this->get('/regie')->assertOk()->assertSee('Challenge du club')->assertSee("Déconnecter l'appareil", false);

        // A second device cannot use it again.
        $this->post('/acces/sortir');
        $this->post('/acces', ['code' => $code->code])->assertSessionHasErrors('code');
        $this->get('/regie')->assertRedirect('/acces');
    }

    public function test_a_code_reaches_only_its_competition_and_the_regie(): void
    {
        $athlete = Athlete::factory()->create(['competition_id' => $this->competition->id, 'statut' => 'a_venir']);
        $other = Competition::factory()->create(['statut' => 'en_cours']);
        $stranger = Athlete::factory()->create(['competition_id' => $other->id, 'statut' => 'a_venir']);

        $this->post('/acces', ['code' => $this->code()->code]);

        $this->postJson('/api/regie/passage/start', ['athlete_id' => $stranger->id])->assertNotFound();
        $this->postJson('/api/regie/passage/start', ['athlete_id' => $athlete->id])->assertOk();

        $this->get('/admin')->assertRedirect('/login');
        $this->get('/appareils')->assertRedirect('/login');
        $this->get('/admin/acces')->assertRedirect('/login');
    }

    public function test_disconnecting_or_closing_ends_the_access(): void
    {
        $code = $this->code();
        $this->post('/acces', ['code' => $code->code]);
        $this->get('/regie')->assertOk();

        $this->asAdmin()->post("/admin/acces/{$code->id}/desactiver")->assertSessionHas('success');
        auth()->logout();
        $this->get('/regie')->assertRedirect('/acces');

        // A closed competition ends every access and refuses new codes.
        $next = $this->code();
        $this->competition->update(['statut' => 'terminee']);
        $this->post('/acces', ['code' => $next->code])->assertSessionHasErrors('code');
    }

    public function test_replacing_a_code(): void
    {
        $code = $this->code();

        $this->asAdmin()->post("/admin/acces/{$code->id}/remplacer")->assertSessionHas('success');

        $this->assertNotNull($code->fresh()->revoque_le);
        $this->assertSame(1, AccessCode::whereNull('revoque_le')->where('role', 'regie')->count());
    }

    public function test_the_codes_of_another_admin_are_out_of_reach(): void
    {
        $theirs = Competition::factory()->create(['user_id' => User::factory()->create()->id]);
        $code = $this->code('regie', null, $theirs);

        $this->asAdmin()->post("/admin/acces/{$code->id}/desactiver")->assertNotFound();
        $this->assertNull($code->fresh()->revoque_le);
    }

    public function test_a_referee_code_fixes_the_position(): void
    {
        $this->competition->update(['format' => 'force_bench', 'nombre_arbitres' => 3]);
        $athlete = Athlete::factory()->create(['competition_id' => $this->competition->id, 'bar_id' => null, 'statut' => 'a_venir', 'numero_tirage' => 1]);
        $athlete->attempts()->create(['mouvement' => 'bench', 'numero' => 1, 'charge' => 80]);
        $engine = app(AttemptService::class);
        $engine->prepare($this->competition);
        $engine->start($engine->next($this->competition->fresh()));

        $code = $this->code('arbitre', 'droit');
        $this->post('/acces', ['code' => $code->code])->assertRedirect(route('arbitre'));

        $this->get('/arbitre')->assertOk()->assertSee('data-poste-impose="droit"', false);
        $this->get('/regie')->assertRedirect('/acces');

        // Another position is refused; its own is taken even from a dead tablet.
        $this->postJson('/api/arbitre/poste', ['poste' => 'gauche', 'appareil' => 'tel'])->assertForbidden();
        app(RefereeService::class)->claim($this->competition, 'droit', 'vieille-tablette');
        $this->postJson('/api/arbitre/poste', ['poste' => 'droit', 'appareil' => 'tel'])->assertOk();
        $this->postJson('/api/arbitre/vote', ['poste' => 'droit', 'appareil' => 'tel', 'blanche' => true])->assertOk();
    }
}
