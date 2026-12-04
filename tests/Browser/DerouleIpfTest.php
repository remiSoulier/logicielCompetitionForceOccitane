<?php

namespace Tests\Browser;

use App\Models\Athlete;
use App\Models\Attempt;
use App\Models\Competition;
use App\Services\AccessCodeService;
use App\Services\CompetitionService;
use Database\Seeders\IpfTestCompetitionSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * An IPF attempt from start to finish on three devices: the régie loads the
 * bar, the referee votes on a phone, the room screen shows the decision,
 * then the régie declares the next attempt.
 */
class DerouleIpfTest extends DuskTestCase
{
    use DatabaseMigrations;

    public function test_one_attempt_on_three_devices(): void
    {
        $this->seed(IpfTestCompetitionSeeder::class);
        $competition = Competition::where('nom', 'Test IPF bench only')->firstOrFail();
        // Athletes not weighed in: removed (an athlete without bodyweight would
        // block the rollback of the test database).
        Athlete::whereNull('poids')->delete();
        $competition->update(['nombre_arbitres' => 1]);
        app(CompetitionService::class)->start($competition);
        Competition::where('id', '!=', $competition->id)->update(['statut' => 'preparation']);

        $this->browse(function (Browser $regie, Browser $arbitre, Browser $salle) use ($competition) {
            $regieCode = app(AccessCodeService::class)->generate($competition, 'regie', null, null);
            $regie->resize(1280, 1000)
                ->visit('/acces/'.$regieCode->code)
                ->click('form button[type=submit]')
                ->waitFor('#ipf-start:not([disabled])')
                ->click('#ipf-start')
                ->waitFor('#ipf-decision:not(.hidden)');

            $code = app(AccessCodeService::class)->generate($competition, 'arbitre', 'centre', null);
            $arbitre->resize(390, 844)
                ->visit('/acces/'.$code->code)
                ->click('form button[type=submit]')
                ->waitFor('#ab-vote:not(.hidden)', 10)
                ->click('[data-vote="blanche"]')
                ->waitUntil('document.querySelector("#ab-result-text").textContent.includes("valide")', 10);

            $salle->resize(1920, 1080)
                ->visit('/live')
                ->waitUntil('document.querySelector("#s-verdict").textContent.includes("valide")')
                ->assertPresent('#s-lights .lampe-blanche')
                ->screenshot('deroule-salle');

            // Back on the régie (no live updates in tests: reload), the next attempt is declared.
            $regie->visit('/regie')
                ->waitUntil('document.querySelector("#ipf-last-text").textContent.includes("valide")')
                // Too heavy: the régie shows the reason, nothing is saved.
                ->type('#ipf-sheet form input', '1000')
                ->click('#ipf-sheet form button')
                ->waitUntil('!document.querySelector("#ipf-error").classList.contains("hidden")')
                ->screenshot('deroule-regie-erreur');
        });

        $decided = Attempt::whereHas('athlete', fn ($q) => $q->where('competition_id', $competition->id))->where('statut', 'valide')->get();
        $this->assertCount(1, $decided);
        $this->assertSame('arbitres', $decided->first()->decide_par);
    }
}
