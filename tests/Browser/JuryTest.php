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
 * IPF jury page in a real Chrome: a decision corrected, then an attempt
 * granted again, both in the jury's history.
 */
class JuryTest extends DuskTestCase
{
    use DatabaseMigrations;

    public function test_the_jury_corrects_then_grants_an_attempt_to_redo(): void
    {
        $competition = Competition::factory()->create(['format' => 'force_3', 'statut' => 'en_cours', 'nom' => 'Open Jury'])->fresh();
        foreach ([['Léa', 'Garcia', 1, 100], ['Inès', 'Martin', 2, 110]] as [$prenom, $nom, $lot, $squat]) {
            $athlete = Athlete::factory()->create([
                'competition_id' => $competition->id, 'prenom' => $prenom, 'nom' => $nom, 'sexe' => 'F', 'poids' => 60,
                'bar_id' => null, 'numero_tirage' => $lot, 'statut' => 'a_venir',
            ]);
            $athlete->attempts()->create(['mouvement' => 'squat', 'numero' => 1, 'charge' => $squat]);
        }
        $engine = app(AttemptService::class);
        $engine->prepare($competition);
        $first = $engine->next($competition->fresh());
        $engine->start($first);
        $engine->decide($first->fresh(), true);

        $code = app(AccessCodeService::class)->generate($competition, 'jury', null, null);
        $this->browse(function (Browser $browser) use ($code) {
            $browser->resize(1280, 1000)
                ->visit('/acces/'.$code->code)
                ->click('form button[type=submit]')
                ->waitUntil('document.querySelector("#jury-attempts").textContent.includes("Léa Garcia")')
                ->waitUntil('document.querySelector("#jury-attempts").textContent.includes("Valide")')
                ->screenshot('jury-avant')
                ->click('[data-correct]')
                ->acceptDialog()
                ->waitUntil('document.querySelector("#jury-attempts").textContent.includes("Refusé")')
                ->waitUntil('document.querySelector("#jury-history").textContent.includes("valide → refusé")')
                ->click('[data-redo]')
                ->waitFor('[data-redo-row] form')
                ->select('[data-redo-row] select[name=motif]', 'chargement')
                ->click('[data-redo-row] form button:not([type=button])')
                ->acceptDialog()
                ->waitUntil('document.querySelector("#jury-history").textContent.includes("Barre mal chargée")')
                ->waitUntil('document.querySelector("#jury-attempts").textContent.includes("Aucun essai jugé")')
                ->screenshot('jury-apres');
        });

        $this->assertSame('a_venir', Athlete::where('nom', 'Garcia')->first()->attempts()->where('mouvement', 'squat')->where('numero', 1)->value('statut'));
    }
}
