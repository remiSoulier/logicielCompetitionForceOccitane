<?php

namespace Tests\Browser;

use App\Models\Athlete;
use App\Models\Attempt;
use App\Models\Competition;
use App\Services\AccessCodeService;
use App\Services\AttemptService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Referee page on a phone: access code, position fixed by it, four round
 * buttons (one tap: white, red, blue or yellow), a card added in one tap,
 * then the lights of the decision.
 */
class ArbitreTest extends DuskTestCase
{
    use DatabaseMigrations;

    public function test_a_referee_gives_a_red_light_with_cards(): void
    {
        // Two referees: the attempt waits for the second one, the card can be added.
        $competition = Competition::factory()->create(['format' => 'force_bench', 'statut' => 'en_cours', 'nombre_arbitres' => 2, 'nom' => 'Open Dusk'])->fresh();
        $athlete = Athlete::factory()->create([
            'competition_id' => $competition->id, 'prenom' => 'Léa', 'nom' => 'Garcia', 'sexe' => 'F',
            'poids' => 60, 'bar_id' => null, 'numero_tirage' => 1, 'statut' => 'a_venir',
        ]);
        $athlete->attempts()->create(['mouvement' => 'bench', 'numero' => 1, 'charge' => 60]);
        $engine = app(AttemptService::class);
        $engine->prepare($competition);
        $engine->start($engine->next($competition->fresh()));

        $this->browse(function (Browser $browser) use ($competition) {
            // The referee scans the QR code of their access code, then one tap.
            $code = app(AccessCodeService::class)->generate($competition, 'arbitre', 'gauche', null);
            $browser->resize(390, 844)
                ->visit('/acces/'.$code->code)
                ->screenshot('arbitre-code')
                ->click('form button[type=submit]')
                // The code fixes the position (left): no choice to make.
                ->waitUntil('document.querySelector("#ab-athlete").textContent.includes("Léa Garcia")')
                // The reason of each card for the bench press, under its round.
                ->waitUntil('document.querySelector("[data-reason=rouge]").textContent.includes("poitrine")')
                ->screenshot('arbitre-vote')
                // One tap: red light with the red card…
                ->click('[data-vote="rouge"]')
                ->waitFor('#ab-add-cards:not(.hidden)')
                // …then the blue card added in one tap.
                ->click('#ab-add-list button[aria-label*="bleu"]')
                ->waitUntil('document.querySelectorAll("#ab-sent-cards span").length === 2')
                ->screenshot('arbitre-cartons');
        });

        $attempt = Attempt::where('athlete_id', $athlete->id)->where('numero', 1)->first();
        $this->assertSame('en_cours', $attempt->statut); // waiting for the other referee
        $this->assertSame(['rouge', 'bleu'], $attempt->decisions()->first()->cartons);
        $this->assertFalse($attempt->decisions()->first()->blanche);
    }
}
