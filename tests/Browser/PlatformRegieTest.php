<?php

namespace Tests\Browser;

use App\Models\Athlete;
use App\Models\Competition;
use App\Services\AccessCodeService;
use App\Services\AttemptService;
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
        $admin = \App\Models\User::factory()->create();
        $competition = Competition::factory()->create(['user_id' => $admin->id, 'format' => 'force_bench', 'statut' => 'en_cours', 'nom' => 'Open à deux plateaux'])->fresh();
        foreach (['Vague 1', 'Vague 2'] as $i => $nom) {
            $competition->passageGroups()->create(['nom' => $nom, 'ordre' => $i + 1]);
        }

        $this->browse(function (Browser $browser) use ($admin, $competition) {
            $browser->loginAs($admin)->resize(1280, 1000)
                ->visit('/admin')
                ->press('→')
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
}
