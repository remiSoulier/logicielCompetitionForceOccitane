<?php

namespace Tests\Feature;

use App\Models\Athlete;
use App\Models\Competition;
use App\Models\Record;
use App\Models\User;
use App\Services\IpfRankingService;
use App\Services\OpenPowerliftingExportService;
use App\Services\RecordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * IPF divisions per athlete: classic (raw) and equipped ranked apart, each
 * with its GL coefficients, records and OpenPowerlifting equipment.
 */
class EquipmentDivisionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Competition $competition;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();
        $this->admin = User::factory()->create();
        $this->competition = Competition::factory()->create(['user_id' => $this->admin->id, 'format' => 'force_3', 'statut' => 'en_cours', 'date' => '2027-03-14'])->fresh();
        $this->actingAs($this->admin)->post("/admin/competitions/{$this->competition->id}/entrer");
    }

    private function lifter(string $nom, string $equipement, float $squat, float $bench, float $deadlift): Athlete
    {
        $weight = $this->competition->weightCategories()->firstOrCreate(['sexe' => 'M', 'nom' => '-93 kg'], ['poids_min' => 83.01, 'poids_max' => 93, 'ordre' => 0]);
        $age = $this->competition->ageCategories()->firstOrCreate(['nom' => 'Senior'], ['age_min' => 24, 'age_max' => 39, 'ordre' => 0]);
        $athlete = Athlete::factory()->create([
            'competition_id' => $this->competition->id, 'prenom' => 'X', 'nom' => $nom, 'sexe' => 'M', 'poids' => 93, 'date_naissance' => '1995-01-01',
            'bar_id' => null, 'weight_category_id' => $weight->id, 'age_category_id' => $age->id, 'equipement' => $equipement, 'statut' => 'termine',
        ]);
        foreach (['squat' => $squat, 'bench' => $bench, 'deadlift' => $deadlift] as $lift => $charge) {
            $athlete->attempts()->create(['mouvement' => $lift, 'numero' => 1, 'charge' => $charge, 'statut' => 'valide', 'decide_le' => now()]);
        }

        return $athlete;
    }

    public function test_equipped_gl_coefficients(): void
    {
        $this->assertEqualsWithDelta(86.76, IpfRankingService::glPoints(800, 93, 'M', false, true), 0.01);
        $this->assertEqualsWithDelta(90.52, IpfRankingService::glPoints(150, 63, 'F', true, true), 0.01);
        $this->assertEqualsWithDelta(91.57, IpfRankingService::glPoints(700, 93, 'M', false), 0.01);
    }

    public function test_classic_and_equipped_are_ranked_apart(): void
    {
        $this->lifter('Raw', 'classique', 250, 160, 290);  // 700
        $this->lifter('Slip', 'equipe', 300, 200, 300);    // 800, equipped

        $data = app(IpfRankingService::class)->serialize($this->competition);

        $this->assertSame(['Senior — Hommes -93 kg', 'Senior — Hommes -93 kg · Équipé'], array_column($data['categories'], 'titre'));
        $this->assertSame(1, $data['categories'][1]['athletes'][0]['rank']);
        $this->assertSame(86.76, $data['categories'][1]['athletes'][0]['gl']);
        // Best lifters: classic and equipped lists; the classic-only key stays for older pages.
        $this->assertSame(['F', 'M', 'F-equipe', 'M-equipe'], array_column($data['meilleurs_listes'], 'key'));
        $this->assertSame('Meilleur athlète — Hommes (équipé)', $data['meilleurs_listes'][3]['titre']);
        $this->assertSame(['Raw'], array_column($data['meilleurs_athletes']['M'], 'nom'));

        // Export: « Single-ply » for the equipped lifter.
        $rows = app(OpenPowerliftingExportService::class)->entries($this->competition);
        $this->assertSame(['Raw', 'Single-ply'], [$rows[1][5], $rows[2][5]]);
    }

    public function test_without_equipped_lifters_nothing_changes(): void
    {
        $this->lifter('Raw', 'classique', 250, 160, 290);

        $data = app(IpfRankingService::class)->serialize($this->competition);
        $this->assertSame(['F', 'M'], array_column($data['meilleurs_listes'], 'key'));
        $this->assertSame(['Senior — Hommes -93 kg'], array_column($data['categories'], 'titre'));
    }

    public function test_records_follow_the_division(): void
    {
        $raw = $this->lifter('Raw', 'classique', 250, 160, 290);
        $equipped = $this->lifter('Slip', 'equipe', 300, 200, 300);
        $base = ['user_id' => $this->admin->id, 'niveau' => 'regional', 'sexe' => 'M', 'categorie_poids' => '-93 kg', 'categorie_age' => 'Senior', 'mouvement' => 'squat'];
        Record::create($base + ['equipement' => 'classique', 'charge' => 240]);
        Record::create($base + ['equipement' => 'equipe', 'charge' => 320]);

        $service = app(RecordService::class);
        $this->assertCount(1, $service->threatened($raw->attempts()->where('mouvement', 'squat')->first(), 250));
        $this->assertCount(0, $service->threatened($equipped->attempts()->where('mouvement', 'squat')->first(), 300));

        // Records page: entry and CSV import with the optional column.
        $this->actingAs($this->admin)->post('/admin/records', array_merge($base, ['equipement' => 'equipe', 'mouvement' => 'bench', 'charge' => 210]))->assertSessionHas('success');
        $this->assertSame('equipe', Record::where('mouvement', 'bench')->value('equipement'));
        $csv = "niveau;sexe;equipement;categorie_poids;categorie_age;mouvement;charge\nregional;M;equipe;-93 kg;Senior;squat;330\nregional;M;;-93 kg;Senior;deadlift;300\n";
        $this->actingAs($this->admin)->post('/admin/records/import', ['fichier' => UploadedFile::fake()->createWithContent('r.csv', $csv)])
            ->assertSessionHas('success', '1 record(s) ajouté(s), 1 mis à jour.');
        $this->assertEquals(330, (float) Record::where(['equipement' => 'equipe', 'mouvement' => 'squat'])->value('charge'));
    }

    public function test_the_division_is_set_at_registration(): void
    {
        $this->actingAs($this->admin)->get('/admin/athletes/create')->assertSee('Classique (raw)')->assertSee('Équipé');
        $athlete = $this->lifter('Raw', 'classique', 250, 160, 290);
        $this->actingAs($this->admin)->put("/admin/athletes/{$athlete->id}", [
            'nom' => 'Raw', 'prenom' => 'X', 'sexe' => 'M', 'date_naissance' => '1995-01-01', 'equipement' => 'equipe',
        ]);
        $this->assertTrue($athlete->fresh()->isEquipped());
    }
}
