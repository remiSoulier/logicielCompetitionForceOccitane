<?php

namespace Tests\Feature;

use App\Models\Competition;
use App\Models\User;
use App\Support\Theme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * The organiser's theme (club name, main colour, logo) on their
 * competitions; the Force Occitane charter by default.
 */
class ThemeTest extends TestCase
{
    use RefreshDatabase;

    /** A 1×1 transparent PNG. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    public function test_by_default_the_force_occitane_charter(): void
    {
        $competition = Competition::factory()->create();

        $this->get("/c/{$competition->code_public}/live")->assertOk()
            ->assertSee('--fo-red: 215 25 32', false)
            ->assertSee('images/logo-force-occitane.png');
        $this->assertSame(Theme::default()->nom, Theme::of(null)->nom);
    }

    public function test_an_organiser_sets_their_club_colour_and_logo(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)->get('/admin/apparence')->assertOk()->assertSee('Couleur principale');
        $this->actingAs($admin)->put('/admin/apparence', [
            'theme_nom' => 'Club de Lunel',
            'theme_couleur' => '#1f4fd1',
            'logo' => UploadedFile::fake()->createWithContent('logo.png', base64_decode(self::PNG)),
        ])->assertSessionHas('success');

        $admin->refresh();
        $this->assertSame('#1F4FD1', $admin->theme_couleur);
        $this->assertSame('image/png', $admin->theme_logo_type);

        // The screens of their competition take it.
        $competition = Competition::factory()->create(['user_id' => $admin->id]);
        $theme = Theme::of($admin);
        $this->get("/c/{$competition->code_public}/live")->assertOk()
            ->assertSee('--fo-red: 31 79 209', false)
            ->assertSee($theme->logoUrl(), false)
            ->assertSee('Club de Lunel');
        $this->getJson("/c/{$competition->code_public}/api/live")
            ->assertJsonPath('competition.theme', ['nom' => 'Club de Lunel', 'couleur' => '#1F4FD1']);

        // The logo is served, cached, with its type.
        $this->get($theme->logoUrl())->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        // The administration too: club name in the header.
        $this->actingAs($admin)->get('/admin/competitions')->assertSee('Lunel');
    }

    public function test_each_competition_shows_its_organisers_theme(): void
    {
        $blue = User::factory()->create(['theme_nom' => 'Club bleu', 'theme_couleur' => '#1F4FD1']);
        $green = User::factory()->create(['theme_nom' => 'Club vert', 'theme_couleur' => '#1E9A4A']);
        $first = Competition::factory()->create(['user_id' => $blue->id]);
        $second = Competition::factory()->create(['user_id' => $green->id]);

        $this->get("/c/{$first->code_public}/chargeurs")->assertSee('Club bleu')->assertDontSee('Club vert');
        $this->get("/c/{$second->code_public}/classement")->assertSee('--fo-red: 30 154 74', false);
    }

    public function test_wrong_settings_are_refused(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)->put('/admin/apparence', ['theme_couleur' => 'rouge'])->assertSessionHasErrors('theme_couleur');
        $this->actingAs($admin)->put('/admin/apparence', ['logo' => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml')])
            ->assertSessionHasErrors('logo');
        $this->actingAs($admin)->put('/admin/apparence', ['logo' => UploadedFile::fake()->image('gros.png')->size(600)])
            ->assertSessionHasErrors('logo');
    }

    public function test_back_to_the_default_charter(): void
    {
        $admin = User::factory()->create(['theme_nom' => 'Club bleu', 'theme_couleur' => '#1F4FD1', 'theme_logo' => self::PNG, 'theme_logo_type' => 'image/png']);

        $this->actingAs($admin)->post('/admin/apparence/defaut')->assertSessionHas('success');

        $this->assertNull($admin->fresh()->theme_couleur);
        $this->get("/theme/logo/{$admin->id}")->assertNotFound();
    }

    public function test_the_launchers_get_the_code_of_the_competition_in_progress(): void
    {
        Competition::factory()->create(['statut' => 'terminee']);
        $current = Competition::factory()->create(['statut' => 'en_cours', 'nom' => 'Open de printemps']);

        $this->artisan('fo:code-ecrans')->expectsOutput("{$current->code_public}\tOpen de printemps")->assertSuccessful();
    }
}
