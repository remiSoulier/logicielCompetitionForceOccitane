<?php

namespace Tests\Browser;

use App\Models\Athlete;
use App\Models\Competition;
use App\Services\AttemptService;
use App\Services\RefereeService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * IPF screens in a real Chrome: room screen (clock, then lights and cards),
 * OBS banner, loaders and warm-up room.
 */
class EcransIpfTest extends DuskTestCase
{
    use DatabaseMigrations;

    public function test_the_ipf_screens_follow_an_attempt(): void
    {
        $competition = Competition::factory()->create(['format' => 'force_3', 'statut' => 'en_cours', 'nom' => 'Open IPF Occitanie', 'nombre_arbitres' => 3])->fresh();
        $weight = $competition->weightCategories()->create(['sexe' => 'F', 'nom' => '-63 kg', 'poids_min' => 57.01, 'poids_max' => 63, 'ordre' => 0]);
        $age = $competition->ageCategories()->create(['nom' => 'Senior', 'age_min' => 24, 'age_max' => 39, 'ordre' => 0]);
        $group = $competition->passageGroups()->create(['nom' => 'Vague A', 'ordre' => 1]);
        foreach ([['Léa', 'Garcia', 1, 102.5], ['Inès', 'Martin', 2, 110], ['Zoé', 'Petit', 3, 117.5], ['Emma', 'Roux', 4, 95]] as [$prenom, $nom, $lot, $squat]) {
            $athlete = Athlete::factory()->create([
                'competition_id' => $competition->id, 'prenom' => $prenom, 'nom' => $nom, 'sexe' => 'F', 'poids' => 61,
                'bar_id' => null, 'numero_tirage' => $lot, 'statut' => 'a_venir', 'passage_group_id' => $group->id,
                'weight_category_id' => $weight->id, 'age_category_id' => $age->id,
                'hauteur_rack_squat' => '11', 'hauteur_securites_squat' => '8',
            ]);
            foreach (['squat' => $squat, 'bench' => 60, 'deadlift' => 130] as $lift => $charge) {
                $athlete->attempts()->create(['mouvement' => $lift, 'numero' => 1, 'charge' => $charge]);
            }
        }
        $engine = app(AttemptService::class);
        $engine->prepare($competition);
        $engine->start($engine->next($competition->fresh())); // Emma 95 on the platform

        $this->browse(function (Browser $browser) use ($competition) {
            $browser->resize(1920, 1080)
                ->visit('/live')
                ->waitUntil('document.querySelector("#s-lastname").textContent.includes("Roux")')
                ->assertVisible('#s-clock')
                ->screenshot('ipf-salle-essai')
                ->visit('/chargeurs')
                ->waitUntil('document.querySelector("#c-name").textContent.includes("Emma")')
                ->screenshot('ipf-chargeurs')
                ->visit('/chauffe')
                ->waitUntil('document.querySelector("#w-current-name").textContent.includes("Emma")')
                ->screenshot('ipf-chauffe');

            $referees = app(RefereeService::class);
            $referees->vote($competition->fresh(), 'gauche', true);
            $referees->vote($competition->fresh(), 'centre', false, ['rouge', 'bleu']);
            $referees->vote($competition->fresh(), 'droit', false, ['rouge']);

            $browser->visit('/live')
                ->waitUntil('document.querySelector("#s-verdict").textContent.includes("refusé")')
                ->assertPresent('#s-lights .lampe-blanche')
                ->assertPresent('#s-lights .carton-bleu')
                ->screenshot('ipf-salle-decision')
                ->resize(1920, 350)
                ->visit('/ecran/passage')
                ->waitUntil('!document.querySelector("#b-lights").classList.contains("hidden")')
                ->assertPresent('#b-lights .lampe-rouge')
                ->screenshot('ipf-bandeau');
        });
    }
}
