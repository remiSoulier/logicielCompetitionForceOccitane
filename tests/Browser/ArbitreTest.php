<?php

namespace Tests\Browser;

use App\Models\Athlete;
use App\Models\Attempt;
use App\Models\Competition;
use App\Services\AttemptService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Referee page on a phone: QR code link, position, red light with cards,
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
            $browser->resize(390, 844)
                ->visit('/arbitre/acces/'.$competition->refereeToken())
                ->waitFor('#ab-posts button')
                ->screenshot('arbitre-poste')
                ->click('#ab-posts button') // seul poste : arbitre central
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
