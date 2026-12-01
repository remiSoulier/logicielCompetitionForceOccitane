<?php

namespace Tests\Feature;

use App\Models\Athlete;
use App\Models\Competition;
use App\Models\User;
use App\Services\ResultSheetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Result sheet of the opened competition: PDF and CSV, max reps and IPF,
 * provisional until the competition is closed.
 */
class ResultSheetTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();
        $this->admin = User::factory()->create();
    }

    private function open(array $attributes): Competition
    {
        $competition = Competition::factory()->create($attributes + ['user_id' => $this->admin->id, 'date' => '2027-03-14', 'lieu' => 'Nîmes'])->fresh();
        $this->actingAs($this->admin)->post("/admin/competitions/{$competition->id}/entrer");

        return $competition;
    }

    private function ipfCompetition(): Competition
    {
        $competition = $this->open(['format' => 'force_3', 'statut' => 'terminee', 'nom' => 'Open IPF']);
        $weight = $competition->weightCategories()->create(['sexe' => 'F', 'nom' => '-63 kg', 'poids_min' => 57, 'poids_max' => 63, 'ordre' => 0]);
        $age = $competition->ageCategories()->create(['nom' => 'Senior', 'age_min' => 24, 'age_max' => 39, 'ordre' => 0]);
        $athlete = Athlete::factory()->create([
            'competition_id' => $competition->id, 'prenom' => 'Léa', 'nom' => 'Garcia', 'club' => 'Club A', 'sexe' => 'F', 'poids' => 61.4,
            'bar_id' => null, 'weight_category_id' => $weight->id, 'age_category_id' => $age->id, 'statut' => 'termine',
        ]);
        foreach (['squat' => [120, 127.5, 130], 'bench' => [65, 70, 72.5], 'deadlift' => [150, 160, 165]] as $lift => $charges) {
            foreach ($charges as $i => $charge) {
                $athlete->attempts()->create(['mouvement' => $lift, 'numero' => $i + 1, 'charge' => $charge,
                    'statut' => $i === 2 ? 'refuse' : 'valide', 'decide_le' => now()->addMinutes($i)]);
            }
        }

        return $competition;
    }

    public function test_the_ipf_sheet_has_the_attempts_total_and_gl_points(): void
    {
        $competition = $this->ipfCompetition();

        $sheet = app(ResultSheetService::class)->build($competition);
        $this->assertFalse($sheet['provisoire']);
        $section = $sheet['sections'][0];
        $this->assertSame('Senior — Femmes -63 kg', $section['titre']);
        $this->assertSame(['Rang', 'Athlète', 'Club', 'PDC', 'SQ1', 'SQ2', 'SQ3', 'DC1', 'DC2', 'DC3', 'SDT1', 'SDT2', 'SDT3', 'Total', 'Points GL'], $section['colonnes']);
        $row = $section['lignes'][0];
        $this->assertSame([1, 'Léa Garcia', 'Club A', '61,4'], array_slice($row, 0, 4));
        $this->assertSame(['v' => '127,5', 's' => 'ok'], $row[5]);
        $this->assertSame(['v' => '130', 's' => 'ko'], $row[6]);
        $this->assertSame('357,5', $row[13]); // 127.5 + 70 + 160
        $this->assertSame('Meilleur athlète · Femmes (points IPF GL)', $sheet['sections'][1]['titre']);

        $csv = $this->actingAs($this->admin)->get('/admin/resultats.csv')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertDownload('resultats-open-ipf-2027-03-14.csv')
            ->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF\"Open IPF\";14/03/2027;Nîmes;\"Résultats officiels\"", $csv);
        $this->assertStringContainsString('1;"Léa Garcia";"Club A";61,4;120;127,5;-130;65;70;-72,5;150;160;-165;357,5;', $csv);

        $pdf = $this->actingAs($this->admin)->get('/admin/resultats.pdf')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload('resultats-open-ipf-2027-03-14.pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_the_max_reps_sheet_by_category_and_provisional_while_in_progress(): void
    {
        $competition = $this->open(['format' => 'max_reps', 'statut' => 'en_cours', 'nom' => 'Challenge 100 kg']);
        $weight = $competition->weightCategories()->create(['sexe' => 'M', 'nom' => '-93 kg', 'poids_max' => 93, 'ordre' => 0]);
        $age = $competition->ageCategories()->create(['nom' => 'Senior', 'ordre' => 0]);
        foreach ([['Tom', 'Arnal', 18], ['Paul', 'Blanc', 21]] as [$prenom, $nom, $reps]) {
            $athlete = Athlete::factory()->create([
                'competition_id' => $competition->id, 'prenom' => $prenom, 'nom' => $nom, 'sexe' => 'M', 'poids' => 90,
                'weight_category_id' => $weight->id, 'age_category_id' => $age->id, 'statut' => 'termine',
            ]);
            $athlete->passages()->create(['repetitions' => $reps, 'statut' => 'termine']);
        }

        $sheet = app(ResultSheetService::class)->build($competition);
        $this->assertTrue($sheet['provisoire']);
        $this->assertSame(['Rang', 'Athlète', 'Club', 'Répétitions'], $sheet['sections'][0]['colonnes']);
        $this->assertSame([[1, 'Paul Blanc', '21'], [2, 'Tom Arnal', '18']],
            array_map(fn ($row) => [$row[0], $row[1], $row[3]], $sheet['sections'][0]['lignes']));

        $csv = $this->actingAs($this->admin)->get('/admin/resultats.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('Résultats provisoires', $csv);
        $this->assertStringStartsWith('%PDF', $this->actingAs($this->admin)->get('/admin/resultats.pdf')->assertOk()->getContent());
        $this->actingAs($this->admin)->get('/admin')->assertSee('Résultats PDF')->assertSee('Résultats CSV');
    }

    public function test_only_the_organiser_of_the_opened_competition_gets_it(): void
    {
        $this->ipfCompetition();

        auth()->logout();
        $this->get('/admin/resultats.pdf')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/admin/resultats.csv')->assertRedirect();
    }
}
