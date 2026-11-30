<?php

namespace Tests\Browser;

use App\Models\Athlete;
use App\Models\Competition;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Local IPF ranking page: categories with the attempts, then best lifter.
 */
class ClassementIpfTest extends DuskTestCase
{
    use DatabaseMigrations;

    public function test_the_ipf_ranking_page(): void
    {
        $competition = Competition::factory()->create(['format' => 'force_3', 'statut' => 'en_cours', 'nom' => 'Open IPF Occitanie'])->fresh();
        $age = $competition->ageCategories()->create(['nom' => 'Senior', 'age_min' => 24, 'age_max' => 39, 'ordre' => 0]);
        $weight = $competition->weightCategories()->create(['sexe' => 'F', 'nom' => '-63 kg', 'poids_min' => 57.01, 'poids_max' => 63, 'ordre' => 0]);

        foreach ([['Léa', 'Garcia', 62.1, 140, 80, 160], ['Inès', 'Martin', 60.4, 140, 80, 160], ['Zoé', 'Petit', 61.8, 150, 85, 170]] as [$prenom, $nom, $poids, $sq, $bp, $dl]) {
            $athlete = Athlete::factory()->create([
                'competition_id' => $competition->id, 'prenom' => $prenom, 'nom' => $nom, 'sexe' => 'F', 'poids' => $poids,
                'bar_id' => null, 'weight_category_id' => $weight->id, 'age_category_id' => $age->id, 'statut' => 'termine',
            ]);
            foreach (['squat' => $sq, 'bench' => $bp, 'deadlift' => $dl] as $lift => $charge) {
                foreach ([[$charge - 10, 'valide'], [$charge, 'valide'], [$charge + 5, 'refuse']] as $i => [$kg, $statut]) {
                    $athlete->attempts()->create(['mouvement' => $lift, 'numero' => $i + 1, 'charge' => $kg, 'statut' => $statut, 'decide_le' => now()]);
                }
            }
        }

        $this->browse(function (Browser $browser) {
            $browser->resize(1280, 900)
                ->visit('/classement')
                ->waitUntil('document.querySelector("#ci-content").textContent.includes("Garcia")')
                ->assertPresent('#ci-content .fo-rank-podium')
                ->screenshot('classement-ipf-categories')
                ->click('[data-view="meilleurs"]')
                ->waitUntil('document.querySelector("#ci-content").textContent.includes("Points GL")')
                ->screenshot('classement-ipf-meilleurs');
        });
    }
}
