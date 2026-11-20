<?php

namespace Tests\Feature;

use App\Models\Athlete;
use App\Models\Competition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RolesTest extends TestCase
{
    use RefreshDatabase;

    private Competition $competition;

    protected function setUp(): void
    {
        parent::setUp();

        $this->competition = Competition::factory()->create(['statut' => 'en_cours']);
        session(['current_competition_id' => $this->competition->id]);
    }

    public function test_home_after_login_depends_on_the_role(): void
    {
        $this->actingAs(User::factory()->create())->get('/dashboard')->assertRedirect(route('admin.dashboard'));
        $this->actingAs(User::factory()->regie()->create())->get('/dashboard')->assertRedirect(route('regie.index'));
    }

    public function test_a_regie_account_can_count_but_not_administer(): void
    {
        Event::fake();
        $regie = User::factory()->regie()->create();
        $athlete = Athlete::factory()->create(['competition_id' => $this->competition->id]);

        // Counting works.
        // No link to the passage-order administration (the « Salle de chauffe » screen may mention the order).
        $this->actingAs($regie)->get('/regie')->assertOk()->assertDontSee(route('admin.ordre-passage.index'));
        $this->actingAs($regie)->postJson('/api/regie/passage/start', ['athlete_id' => $athlete->id])->assertOk();

        // Administration is closed: pages send back to the régie, actions change nothing.
        foreach (['/admin', '/admin/athletes', '/admin/categories', '/admin/ordre-passage', '/admin/competitions'] as $page) {
            $this->actingAs($regie)->get($page)->assertRedirect(route('regie.index'));
        }

        $this->actingAs($regie)->delete("/admin/athletes/{$athlete->id}")->assertRedirect(route('regie.index'));
        $this->assertModelExists($athlete);

        $this->actingAs($regie)->postJson('/admin/ordre-passage/groupes', ['nom' => 'Pirate'])->assertForbidden();
        $this->assertSame(0, $this->competition->passageGroups()->count());
    }

    public function test_an_admin_keeps_full_access(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('Ordre de passage');
        $this->actingAs($admin)->get('/regie')->assertOk();
    }

    public function test_the_command_creates_an_account_and_refuses_a_weak_password(): void
    {
        $this->artisan('fo:compte', ['--email' => 'regie2@example.test', '--name' => 'Table 2', '--role' => 'regie'])
            ->expectsQuestion('Mot de passe', 'password')
            ->expectsOutputToContain('au moins 12 caractères')
            ->expectsQuestion('Mot de passe', 'Barre-100kg!Occitane')
            ->expectsQuestion('Confirmer le mot de passe', 'Barre-100kg!Occitane')
            ->expectsOutputToContain('Compte créé')
            ->assertSuccessful();

        $user = User::where('email', 'regie2@example.test')->firstOrFail();
        $this->assertSame(User::ROLE_REGIE, $user->role);
        $this->assertTrue(Hash::check('Barre-100kg!Occitane', $user->password));
    }

    public function test_the_command_changes_the_role_of_an_existing_account(): void
    {
        $user = User::factory()->create(['email' => 'staff@example.test']);

        $this->artisan('fo:compte', ['--email' => 'staff@example.test', '--role' => 'regie'])
            ->expectsConfirmation('Changer le mot de passe ?', 'no')
            ->expectsOutputToContain('Compte mis à jour')
            ->assertSuccessful();

        $this->assertSame(User::ROLE_REGIE, $user->fresh()->role);
    }

    public function test_a_new_password_must_be_strong(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->from('/profile')->put('/password', [
            'current_password' => 'password',
            'password' => 'motdepasse',
            'password_confirmation' => 'motdepasse',
        ])->assertSessionHasErrorsIn('updatePassword', 'password');
    }

    public function test_the_regie_knows_when_the_next_athlete_cannot_be_ranked(): void
    {
        Athlete::factory()->create([
            'competition_id' => $this->competition->id,
            'weight_category_id' => null,
            'age_category_id' => null,
        ]);

        $this->getJson('/api/competition/live')->assertOk()->assertJsonPath('nextAthlete.category_label', null);

        $this->actingAs(User::factory()->regie()->create())->get('/regie')
            ->assertOk()
            ->assertSee('le résultat de cet athlète n\'apparaîtra pas au classement', false);
    }
}
