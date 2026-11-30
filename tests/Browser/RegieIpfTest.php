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
 * IPF régie clicked in a real Chrome: bar loaded, decision, declaration.
 */
class RegieIpfTest extends DuskTestCase
{
    use DatabaseMigrations;

    public function test_an_attempt_is_loaded_judged_and_the_next_one_declared(): void
    {
        $competition = Competition::factory()->create(['format' => 'force_3', 'statut' => 'en_cours', 'nom' => 'Open Dusk'])->fresh();
        $weight = $competition->weightCategories()->create(['sexe' => 'F', 'nom' => '-63 kg', 'poids_min' => 57.01, 'poids_max' => 63, 'ordre' => 0]);
        $age = $competition->ageCategories()->create(['nom' => 'Senior', 'age_min' => 24, 'age_max' => 39, 'ordre' => 0]);

        foreach ([['Léa', 'Garcia', 1, 100], ['Inès', 'Martin', 2, 110]] as [$prenom, $nom, $lot, $squat]) {
            $athlete = Athlete::factory()->create([
                'competition_id' => $competition->id, 'prenom' => $prenom, 'nom' => $nom, 'sexe' => 'F', 'poids' => 60,
                'bar_id' => null, 'numero_tirage' => $lot, 'statut' => 'a_venir',
                'weight_category_id' => $weight->id, 'age_category_id' => $age->id,
            ]);
            foreach (['squat' => $squat, 'bench' => 60, 'deadlift' => 130] as $lift => $charge) {
                $athlete->attempts()->create(['mouvement' => $lift, 'numero' => 1, 'charge' => $charge]);
            }
        }
        app(AttemptService::class)->prepare($competition);

        // Textes lus sans la mise en capitales de l'affichage (textContent).
        // The régie tablet connects with a régie access code.
        $code = app(AccessCodeService::class)->generate($competition, 'regie', null, null);
        $this->browse(function (Browser $browser) use ($code) {
            $browser->resize(1280, 1000)
                ->visit('/acces/'.$code->code)
                ->click('form button[type=submit]')
                ->waitUntil('document.querySelector("#ipf-name").textContent.includes("Léa")')
                ->waitUntil('document.querySelector("#ipf-lift").textContent.includes("Squat")')
                ->waitUntil('document.querySelector("#ipf-round").textContent.includes("Tour 1 / 3")')
                ->waitUntil('document.querySelector("#ipf-charge").textContent.includes("100 kg")')
                ->screenshot('regie-ipf-avant')
                ->click('#ipf-start')
                ->waitFor('#ipf-decision:not(.hidden)')
                ->assertVisible('#ipf-clock')
                ->click('[data-decision="1"]')
                ->waitUntil('document.querySelector("#ipf-name").textContent.includes("Inès")')
                ->waitUntil('document.querySelector("#ipf-last-text").textContent.includes("valide")')
                // Léa's second attempt: default 102.5 kg until she declares.
                ->waitUntil('document.querySelector("#ipf-sheet").textContent.includes("102,5 kg (défaut)")')
                ->type('#ipf-sheet form input', '107.5')
                ->click('#ipf-sheet form button')
                ->waitUntil('!document.querySelector("#ipf-sheet").textContent.includes("(défaut)")')
                ->waitUntil('document.querySelector("#ipf-sheet").textContent.includes("107,5 kg")')
                ->screenshot('regie-ipf-apres');
        });

        $this->assertSame(107.5, (float) Athlete::where('nom', 'Garcia')->first()->attempts()->where('mouvement', 'squat')->where('numero', 2)->value('charge'));
    }
}
