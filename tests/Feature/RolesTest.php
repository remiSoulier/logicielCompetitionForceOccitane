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
    }

    public function test_a_regie_tablet_can_count_but_not_administer(): void
    {
        Event::fake();
        session()->forget('current_competition_id');
        $athlete = Athlete::factory()->create(['competition_id' => $this->competition->id]);
        $tablet = $this->asRegie($this->competition);

        // Counting works.
        // No link to the passage-order administration (the « Salle de chauffe » screen may mention the order).
        $tablet->get('/regie')->assertOk()->assertDontSee(route('admin.ordre-passage.index'));
        $tablet->postJson('/api/regie/passage/start', ['athlete_id' => $athlete->id])->assertOk();

        // Administration is closed: it needs an organiser account.
        foreach (['/admin', '/admin/athletes', '/admin/categories', '/admin/ordre-passage', '/admin/competitions'] as $page) {
            $tablet->get($page)->assertRedirect('/login');
        }

        $tablet->delete("/admin/athletes/{$athlete->id}")->assertRedirect('/login');
        $this->assertModelExists($athlete);

        $tablet->postJson('/admin/ordre-passage/groupes', ['nom' => 'Pirate'])->assertUnauthorized();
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
        $this->artisan('fo:compte', ['--email' => 'orga2@example.test', '--name' => 'Organisateur 2'])
            ->expectsQuestion('Mot de passe', 'password')
            ->expectsOutputToContain('au moins 12 caractères')
            ->expectsQuestion('Mot de passe', 'Barre-100kg!Occitane')
            ->expectsQuestion('Confirmer le mot de passe', 'Barre-100kg!Occitane')
            ->expectsOutputToContain('Compte créé')
            ->assertSuccessful();

        $user = User::where('email', 'orga2@example.test')->firstOrFail();
        $this->assertSame(User::ROLE_ADMIN, $user->role);
        $this->assertTrue(Hash::check('Barre-100kg!Occitane', $user->password));
    }

    public function test_the_command_updates_an_existing_account(): void
    {
        $user = User::factory()->create(['email' => 'staff@example.test', 'role' => 'regie']);

        $this->artisan('fo:compte', ['--email' => 'staff@example.test'])
            ->expectsConfirmation('Changer le mot de passe ?', 'no')
            ->expectsOutputToContain('Compte mis à jour')
            ->assertSuccessful();

        // Every account is an organiser now.
        $this->assertSame(User::ROLE_ADMIN, $user->fresh()->role);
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

        session()->forget('current_competition_id');
        $this->asRegie($this->competition)->get('/regie')
            ->assertOk()
            ->assertSee('le résultat de cet athlète n\'apparaîtra pas au classement', false);
    }
}
