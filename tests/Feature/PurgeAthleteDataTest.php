<?php

namespace Tests\Feature;

use App\Models\Athlete;
use App\Models\Competition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurgeAthleteDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_closed_competition_is_anonymised_and_keeps_its_results(): void
    {
        $competition = Competition::factory()->create(['statut' => 'terminee']);
        $athlete = Athlete::factory()->create([
            'competition_id' => $competition->id,
            'prenom' => 'Léa', 'nom' => 'Garcia', 'club' => 'Force du Sud',
            'date_naissance' => '1998-07-14', 'statut' => 'termine',
        ]);
        $athlete->passages()->create(['repetitions' => 27, 'statut' => 'termine']);

        $this->artisan('fo:purger-donnees', ['competition' => $competition->id])
            ->expectsConfirmation("« {$competition->nom} » : anonymiser 1 athlète(s) (noms, clubs, jour et mois de naissance ; résultats conservés) ? C'est irréversible.", 'yes')
            ->expectsOutputToContain('1 athlète(s) anonymisé(s)')
            ->assertSuccessful();

        $athlete->refresh();
        $this->assertSame('Athlète n° 001', $athlete->nomComplet());
        $this->assertNull($athlete->club);
        $this->assertSame('1998-01-01', $athlete->date_naissance->toDateString());
        $this->assertSame(27, $athlete->passages()->first()->repetitions);
    }

    public function test_athletes_can_be_deleted_instead(): void
    {
        $competition = Competition::factory()->create(['statut' => 'terminee']);
        Athlete::factory()->count(2)->create(['competition_id' => $competition->id]);

        $this->artisan('fo:purger-donnees', ['competition' => $competition->id, '--supprimer' => true])
            ->expectsConfirmation("« {$competition->nom} » : SUPPRIMER 2 athlète(s) et tous leurs passages ? C'est irréversible.", 'yes')
            ->assertSuccessful();

        $this->assertSame(0, $competition->athletes()->count());
    }

    public function test_a_competition_still_running_is_never_purged(): void
    {
        $competition = Competition::factory()->create(['statut' => 'en_cours']);
        $athlete = Athlete::factory()->create(['competition_id' => $competition->id, 'nom' => 'Garcia']);

        $this->artisan('fo:purger-donnees', ['competition' => $competition->id])
            ->expectsOutputToContain("n'est pas terminée")
            ->assertFailed();

        $this->assertSame('Garcia', $athlete->fresh()->nom);
    }

    public function test_nothing_changes_without_confirmation(): void
    {
        $competition = Competition::factory()->create(['statut' => 'terminee']);
        $athlete = Athlete::factory()->create(['competition_id' => $competition->id, 'nom' => 'Garcia']);

        $this->artisan('fo:purger-donnees', ['competition' => $competition->id])
            ->expectsConfirmation("« {$competition->nom} » : anonymiser 1 athlète(s) (noms, clubs, jour et mois de naissance ; résultats conservés) ? C'est irréversible.", 'no')
            ->expectsOutputToContain('Rien n\'a été modifié')
            ->assertSuccessful();

        $this->assertSame('Garcia', $athlete->fresh()->nom);
    }
}
