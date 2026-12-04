<?php

namespace Tests\Browser;

use App\Models\Athlete;
use App\Models\Attempt;
use App\Models\Competition;
use App\Models\User;
use App\Services\AccessCodeService;
use App\Services\AttemptService;
use App\Services\PauseService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The régie tablet of Plateau 2 in a real Chrome: it shows and starts
 * Plateau 2's attempt, Plateau 1 is untouched.
 */
class PlatformRegieTest extends DuskTestCase
{
    use DatabaseMigrations;

    public function test_the_regie_of_plateau_2_runs_plateau_2(): void
    {
        $competition = Competition::factory()->create(['format' => 'force_bench', 'statut' => 'en_cours', 'nom' => 'Deux plateaux'])->fresh();
        $first = $competition->platform();
        $second = $competition->plateaux()->create(['nom' => 'Plateau 2', 'ordre' => 2]);
        $groupA = $competition->passageGroups()->create(['nom' => 'A', 'ordre' => 1, 'plateau_id' => $first->id]);
        $groupB = $competition->passageGroups()->create(['nom' => 'B', 'ordre' => 2, 'plateau_id' => $second->id]);
        foreach ([['Ana', $groupA, 80], ['Bea', $groupB, 90]] as $i => [$nom, $group, $charge]) {
            $athlete = Athlete::factory()->create([
                'competition_id' => $competition->id, 'prenom' => 'X', 'nom' => $nom, 'sexe' => 'F', 'poids' => 60,
                'bar_id' => null, 'numero_tirage' => $i + 1, 'statut' => 'a_venir', 'passage_group_id' => $group->id,
            ]);
            $athlete->attempts()->create(['mouvement' => 'bench', 'numero' => 1, 'charge' => $charge]);
        }
        app(AttemptService::class)->prepare($competition);

        $code = app(AccessCodeService::class)->generate($competition, 'regie', null, null, $second);
        $this->browse(function (Browser $browser) use ($code) {
            $browser->resize(1280, 1000)
                ->visit('/acces/'.$code->code)
                ->click('form button[type=submit]')
                ->waitUntil('document.querySelector("#ipf-name").textContent.includes("Bea")')
                ->waitUntil('document.querySelector("#ipf-flight").textContent.includes("B")')
                ->click('#ipf-start')
                ->waitFor('#ipf-decision:not(.hidden)')
                ->screenshot('plateau-2-regie');
        });

        // The room screen of Plateau 2 shows Bea on the platform; Plateau 1's shows Ana next.
        $this->browse(function (Browser $browser) use ($competition) {
            $browser->resize(1600, 900)
                ->visit("/c/{$competition->code_public}/p/2/live")
                ->waitUntil('document.querySelector("#ipf-salle-root").textContent.includes("Bea")')
                ->screenshot('plateau-2-ecran')
                ->visit("/c/{$competition->code_public}/live")
                ->waitUntil('document.querySelector("#ipf-salle-root").textContent.includes("Ana")')
                ->assertDontSeeIn('#ipf-salle-root', 'BEA');
        });

        $this->assertSame(Athlete::where('nom', 'Bea')->value('id'), $second->fresh()->athlete_en_cours_id);
        $this->assertNull($first->fresh()->athlete_en_cours_id);
    }

    public function test_the_organiser_manages_platforms_and_groups(): void
    {
        $admin = User::factory()->create();
        $competition = Competition::factory()->create(['user_id' => $admin->id, 'format' => 'force_bench', 'statut' => 'en_cours', 'nom' => 'Open à deux plateaux'])->fresh();
        foreach (['Vague 1', 'Vague 2'] as $i => $nom) {
            $competition->passageGroups()->create(['nom' => $nom, 'ordre' => $i + 1]);
        }

        $this->browse(function (Browser $browser) use ($admin, $competition) {
            $browser->loginAs($admin)->resize(1280, 1000)
                ->visit('/admin/competitions')
                ->click('form[action$="/competitions/'.$competition->id.'/entrer"] button')
                ->waitForLocation('/admin')
                ->visit('/admin/ordre-passage')
                ->type('input[name="nom"][placeholder="Plateau 2"]', 'Plateau Est')
                ->press('AJOUTER UN PLATEAU')
                ->waitForText('ajouté')
                ->select('#plateau-'.$competition->passageGroups()->where('nom', 'Vague 2')->value('id'), (string) $competition->plateaux()->where('nom', 'Plateau Est')->value('id'))
                ->waitForText('passe sur')
                ->screenshot('plateaux-ordre-passage');
        });

        $this->assertSame($competition->plateaux()->where('nom', 'Plateau Est')->value('id'), $competition->passageGroups()->where('nom', 'Vague 2')->value('plateau_id'));
    }

    public function test_the_racks_page_saves_a_rack_setting(): void
    {
        $admin = User::factory()->create();
        $competition = Competition::factory()->create(['user_id' => $admin->id, 'format' => 'force_3', 'statut' => 'preparation', 'nom' => 'Open racks'])->fresh();
        $athlete = Athlete::factory()->create(['competition_id' => $competition->id, 'prenom' => 'Léa', 'nom' => 'Garcia', 'sexe' => 'F', 'bar_id' => null, 'poids' => 61]);

        $this->browse(function (Browser $browser) use ($admin, $competition) {
            $browser->loginAs($admin)->resize(1280, 900)
                ->visit('/admin/competitions')
                ->click('form[action$="/competitions/'.$competition->id.'/entrer"] button')
                ->waitForLocation('/admin')
                ->visit('/admin/racks')
                ->type('input[data-field="hauteur_rack_squat"]', '12')
                ->type('input[data-field="hauteur_rack"]', '5')
                ->type('input[data-field="hauteur_securites"]', '3')
                ->keys('input[data-field="hauteur_securites"]', '{tab}')
                ->waitForText('✓ Réglé')
                ->screenshot('racks');
        });

        $this->assertSame(['12', '5', '3'], [$athlete->fresh()->hauteur_rack_squat, $athlete->fresh()->hauteur_rack, $athlete->fresh()->hauteur_securites]);
    }

    public function test_the_warm_up_room_shows_the_attempt_clock_and_the_break(): void
    {
        $competition = Competition::factory()->create(['format' => 'force_bench', 'statut' => 'en_cours', 'nom' => 'Chauffe'])->fresh();
        foreach ([['Ana', 80], ['Bea', 90], ['Cid', 100]] as $i => [$nom, $charge]) {
            $athlete = Athlete::factory()->create([
                'competition_id' => $competition->id, 'prenom' => 'X', 'nom' => $nom, 'sexe' => 'F', 'poids' => 60,
                'bar_id' => null, 'numero_tirage' => $i + 1, 'statut' => 'a_venir',
            ]);
            $athlete->attempts()->create(['mouvement' => 'bench', 'numero' => 1, 'charge' => $charge]);
        }
        $engine = app(AttemptService::class);
        $engine->prepare($competition);
        $engine->start($engine->next($competition));

        $this->browse(function (Browser $browser) use ($competition) {
            $browser->resize(1600, 900)
                ->visit("/c/{$competition->code_public}/chauffe")
                ->waitFor('#w-clock:not(.hidden)')
                ->waitUntil('/^[01]:\\d\\d$/.test(document.querySelector("#w-clock").textContent.trim())')
                ->screenshot('chauffe-chrono')
                // Loaders: the athlete on the platform and only the next one.
                ->visit("/c/{$competition->code_public}/chargeurs")
                ->waitFor('#c-next:not(.hidden)')
                ->waitUntil('document.querySelectorAll("#c-next-list li").length === 1')
                // Raw text (the screen shows it in capitals).
                ->waitUntil('document.querySelector("#c-next-list").textContent.includes("X Bea") && !document.querySelector("#c-next-list").textContent.includes("X Cid")')
                ->screenshot('chargeurs-prochain');
        });

        // Judged, then a break: the countdown replaces the clock.
        $engine->decide(Attempt::where('statut', 'en_cours')->first(), true);
        app(PauseService::class)->start($competition->fresh(), 10, null);
        $this->browse(function (Browser $browser) use ($competition) {
            $browser->visit("/c/{$competition->code_public}/chauffe")
                ->waitFor('#w-pause:not(.hidden)')
                ->waitUntil('/^(9|10):\\d\\d$|^0?9:\\d\\d$/.test(document.querySelector("#w-pause-countdown").textContent.trim())')
                ->assertMissing('#w-clock:not(.hidden)')
                ->screenshot('chauffe-pause');
        });
    }

    public function test_the_weigh_in_page_fits_the_screen_on_two_lines(): void
    {
        $admin = User::factory()->create();
        $competition = Competition::factory()->create(['user_id' => $admin->id, 'format' => 'force_3', 'statut' => 'preparation', 'nom' => 'Open pesée'])->fresh();
        foreach (['Garcia', 'Martin'] as $i => $nom) {
            Athlete::factory()->create(['competition_id' => $competition->id, 'prenom' => 'Léa', 'nom' => $nom, 'sexe' => 'F', 'bar_id' => null, 'poids' => null,
                'club' => 'Force Occitane', 'ordre_passage' => $i + 1]);
        }

        $this->browse(function (Browser $browser) use ($admin, $competition) {
            $browser->loginAs($admin)->resize(1280, 900)
                ->visit('/admin/competitions')
                ->click('form[action$="/competitions/'.$competition->id.'/entrer"] button')
                ->waitForLocation('/admin')
                ->visit('/admin/pesee')
                // Nothing wider than the screen.
                ->waitUntil('document.documentElement.scrollWidth <= window.innerWidth')
                // Second line: openers and « hors match », saved like the first one.
                ->type('tbody[data-pesee-row]:first-of-type input[data-field="poids"]', '61.2')
                ->type('tbody[data-pesee-row]:first-of-type input[data-field="premiere_squat"]', '120')
                ->keys('tbody[data-pesee-row]:first-of-type input[data-field="premiere_squat"]', '{tab}')
                ->waitForText('✓ Enregistré')
                ->check('tbody[data-pesee-row]:first-of-type input[data-field="hors_match"]')
                ->waitFor('tbody[data-pesee-row]:first-of-type select[data-field="hors_match_motif"]:not(.hidden)')
                ->screenshot('pesee-deux-lignes');
        });

        $athlete = Athlete::where('nom', 'Garcia')->first();
        $this->assertSame(['61.20', true, 120.0], [$athlete->poids, $athlete->hors_match, $athlete->openers()['squat']]);

        // Athletes without bodyweight block the migrations' rollback (SQLite).
        Athlete::query()->delete();
    }
}
