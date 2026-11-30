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
 * Referee page on a phone: access code, position fixed by it, red light with cards,
 * then the lights of the decision.
 */
class ArbitreTest extends DuskTestCase
{
    use DatabaseMigrations;

    public function test_a_referee_gives_a_red_light_with_cards(): void
    {
        $competition = Competition::factory()->create(['format' => 'force_bench', 'statut' => 'en_cours', 'nombre_arbitres' => 1, 'nom' => 'Open Dusk'])->fresh();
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
            $code = app(AccessCodeService::class)->generate($competition, 'arbitre', 'centre', null);
            $browser->resize(390, 844)
                ->visit('/acces/'.$code->code)
                ->screenshot('arbitre-code')
                ->click('form button[type=submit]')
                // The code fixes the position (central): no choice to make.
                ->waitUntil('document.querySelector("#ab-athlete").textContent.includes("Léa Garcia")')
                ->screenshot('arbitre-vote')
                ->click('#ab-red')
                ->waitFor('#ab-card-list button')
                ->click('#ab-card-list button:nth-child(1)')
                ->click('#ab-card-list button:nth-child(2)')
                ->screenshot('arbitre-cartons')
                ->click('#ab-cards-send')
                ->waitUntil('document.querySelector("#ab-result-text").textContent.includes("Essai refusé")')
                ->screenshot('arbitre-decision');
        });

        $attempt = Attempt::where('athlete_id', $athlete->id)->where('numero', 1)->first();
        $this->assertSame('refuse', $attempt->statut);
        $this->assertSame(['rouge', 'bleu'], $attempt->decisions()->first()->cartons);
    }
}
