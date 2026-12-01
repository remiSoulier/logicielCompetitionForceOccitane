<?php

namespace Tests\Feature;

use App\Models\AgeCategory;
use App\Models\Athlete;
use App\Models\Attempt;
use App\Models\BrokenRecord;
use App\Models\Competition;
use App\Models\Record;
use App\Models\User;
use App\Models\WeightCategory;
use App\Services\AttemptService;
use App\Services\RecordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Records of an IPF organiser: announced before the attempt, flagged after
 * a good lift, validated by the organiser; « non officiel » above the
 * competition's level.
 */
class RecordTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Competition $competition;

    private Athlete $athlete;

    private AttemptService $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->engine = app(AttemptService::class);
        $this->owner = User::factory()->create();
        $this->competition = Competition::factory()->create([
            'user_id' => $this->owner->id, 'format' => 'force_3', 'statut' => 'en_cours',
            'nombre_arbitres' => 3, 'niveau_records' => 'national', 'nom' => 'France Open', 'lieu' => 'Nîmes', 'date' => '2027-03-14',
        ])->fresh();
        session(['current_competition_id' => $this->competition->id]);

        $weight = WeightCategory::factory()->create(['competition_id' => $this->competition->id, 'sexe' => 'F', 'nom' => '-63 kg']);
        $age = AgeCategory::factory()->create(['competition_id' => $this->competition->id, 'nom' => 'Junior']);
        $this->athlete = Athlete::factory()->create([
            'competition_id' => $this->competition->id, 'prenom' => 'Léa', 'nom' => 'Garcia', 'sexe' => 'F', 'poids' => 61,
            'club' => 'Force Occitane', 'bar_id' => null, 'numero_tirage' => 1,
            'weight_category_id' => $weight->id, 'weight_category_manual' => true,
            'age_category_id' => $age->id, 'age_category_manual' => true,
        ]);
        foreach (['squat' => 150, 'bench' => 80, 'deadlift' => 170] as $lift => $charge) {
            $this->athlete->attempts()->create(['mouvement' => $lift, 'numero' => 1, 'charge' => $charge]);
        }
        $this->engine->prepare($this->competition);
    }

    private function record(array $attributes = []): Record
    {
        return Record::create($attributes + [
            'user_id' => $this->owner->id, 'niveau' => 'national', 'sexe' => 'F', 'categorie_poids' => '-63 kg',
            'categorie_age' => 'Junior', 'mouvement' => 'squat', 'charge' => 145, 'detenteur' => 'Ancienne Détentrice',
        ]);
    }

    private function liftFirstSquat(bool $good = true): Attempt
    {
        $attempt = $this->engine->next($this->competition->fresh());
        $this->engine->start($attempt);

        return $this->engine->decide($attempt->fresh(), $good);
    }

    public function test_a_record_attempt_is_announced_then_validated_by_the_organiser(): void
    {
        $record = $this->record();
        $this->record(['niveau' => 'regional', 'charge' => 120, 'categorie_age' => Record::OPEN]);
        $this->record(['niveau' => 'international', 'charge' => 200]); // heavier: not threatened

        // Announced before the attempt, highest level first.
        $this->getJson('/api/competition/ipf')->assertOk()
            ->assertJsonPath('prochain.records', ['Record de France', 'Record régional']);

        $attempt = $this->liftFirstSquat();

        $this->assertSame(2, BrokenRecord::where('essai_id', $attempt->id)->where('officiel', true)->where('statut', 'a_valider')->count());
        $this->getJson('/api/competition/ipf')
            ->assertJsonPath('dernier.records', ['Record de France', 'Record régional'])
            ->assertJsonPath('dernier.records_battus', true);

        // The table changes only after the organiser's validation.
        $this->assertEquals(145, (float) $record->fresh()->charge);
        $this->actingAs($this->owner)->get('/admin/records')->assertOk()->assertSee('À valider (2)')->assertSee('Garcia');

        $broken = BrokenRecord::where('record_id', $record->id)->firstOrFail();
        $this->actingAs($this->owner)->post("/admin/records/battus/{$broken->id}/valider")->assertSessionHas('success');

        $record->refresh();
        $this->assertEquals(150, (float) $record->charge);
        $this->assertSame('Léa Garcia', $record->detenteur);
        $this->assertSame('Force Occitane', $record->club);
        $this->assertSame('2027-03-14', $record->date->toDateString());
        $this->assertSame('France Open, Nîmes', $record->lieu);
        $this->assertSame('valide', $broken->fresh()->statut);
    }

    public function test_a_french_record_in_a_regional_competition_is_shown_but_not_official(): void
    {
        $this->competition->update(['niveau_records' => 'regional']);
        $record = $this->record();

        $this->getJson('/api/competition/ipf')->assertJsonPath('prochain.records', ['Record de France (non officiel)']);

        $this->liftFirstSquat();
        $broken = BrokenRecord::firstOrFail();
        $this->assertFalse($broken->officiel);

        // Not to validate; listed for information only.
        $this->assertCount(0, app(RecordService::class)->pending($this->owner->id));
        $this->actingAs($this->owner)->get('/admin/records')->assertSee('À valider (0)')->assertSee('Records non officiels battus (1)');
        $this->actingAs($this->owner)->post("/admin/records/battus/{$broken->id}/valider")->assertSessionHas('error');
        $this->assertEquals(145, (float) $record->fresh()->charge);
    }

    public function test_no_record_below_the_record_weight_or_for_a_no_lift(): void
    {
        $this->record(['charge' => 150]); // equal: not beaten

        $this->getJson('/api/competition/ipf')->assertJsonPath('prochain.records', []);
        $this->liftFirstSquat();
        $this->assertSame(0, BrokenRecord::count());

        // A no lift beats nothing.
        $this->record(['niveau' => 'regional', 'charge' => 100]);
        $attempt = $this->engine->next($this->competition->fresh());
        Attempt::whereKey($attempt->id)->update(['charge' => 155]);
        $this->engine->start($attempt->fresh());
        $this->engine->decide($attempt->fresh(), false);
        $this->assertSame(0, BrokenRecord::count());
    }

    public function test_a_jury_correction_to_no_lift_withdraws_the_record(): void
    {
        $this->record();
        $attempt = $this->liftFirstSquat();
        $this->assertSame(1, BrokenRecord::count());

        $this->engine->correct($attempt->fresh(), false);
        $this->assertSame(0, BrokenRecord::count());
        $this->getJson('/api/competition/ipf')->assertJsonPath('dernier.records', []);

        $this->engine->correct($attempt->fresh(), true);
        $this->assertSame(1, BrokenRecord::count());
    }

    public function test_the_total_record_is_checked_on_the_deadlift(): void
    {
        $total = $this->record(['mouvement' => 'total', 'charge' => 390]);
        $attempts = $this->athlete->attempts()->where('numero', 1)->get()->keyBy('mouvement');
        $attempts['squat']->update(['statut' => 'valide']);
        $attempts['bench']->update(['statut' => 'valide']);

        $service = app(RecordService::class);
        $this->assertTrue($service->threatened($attempts['deadlift'], 170)->contains('id', $total->id)); // 150 + 80 + 170 = 400
        $this->assertFalse($service->threatened($attempts['deadlift'], 160)->contains('id', $total->id)); // 390: equal
        $this->assertSame(['Record de France du total'], $service->labels($service->threatened($attempts['deadlift'], 170), $this->competition));

        $attempts['deadlift']->update(['statut' => 'valide']);
        $service->detect($attempts['deadlift']->fresh());
        $this->assertEquals(400, (float) BrokenRecord::where('record_id', $total->id)->value('nouvelle_charge'));
    }

    public function test_records_only_apply_to_ipf_competitions_of_their_organiser(): void
    {
        $this->record(['user_id' => User::factory()->create()->id]);
        $this->getJson('/api/competition/ipf')->assertJsonPath('prochain.records', []);

        $broken = BrokenRecord::create([
            'record_id' => $this->record()->id, 'competition_id' => $this->competition->id, 'athlete_id' => $this->athlete->id,
            'ancienne_charge' => 145, 'nouvelle_charge' => 150,
        ]);
        $this->actingAs(User::factory()->create())->post("/admin/records/battus/{$broken->id}/valider")->assertNotFound();
        $this->actingAs(User::factory()->create())->get('/admin/records')->assertOk()->assertDontSee('Ancienne Détentrice');
    }

    public function test_the_organiser_enters_imports_and_deletes_records(): void
    {
        $this->actingAs($this->owner)->post('/admin/records', [
            'niveau' => 'regional', 'sexe' => 'M', 'categorie_poids' => '-93 kg', 'categorie_age' => 'Open',
            'mouvement' => 'bench', 'charge' => 180.5, 'detenteur' => 'Paul Exemple',
        ])->assertSessionHas('success');
        $this->assertSame(1, Record::count());

        $csv = "niveau;sexe;categorie_poids;categorie_age;mouvement;charge;detenteur;club;date;lieu\n"
            ."Régional;H;-93 kg;Open;DC;185;Marc Exemple;Club A;12/05/2025;Lyon\n"
            ."France;Femme;-63 kg;Junior;SDT;190,5;Jeanne Exemple;Club B;2024-06-01;Paris\n"
            ."mondial;F;-63 kg;Junior;squat;abc;;;;\n";
        $this->actingAs($this->owner)->post('/admin/records/import', [
            'fichier' => UploadedFile::fake()->createWithContent('records.csv', $csv),
        ])->assertSessionHas('error', fn ($m) => str_contains($m, '1 record(s) ajouté(s), 1 mis à jour') && str_contains($m, 'Ligne 4'));

        $bench = Record::where('mouvement', 'bench')->firstOrFail();
        $this->assertEquals(185, (float) $bench->charge);
        $this->assertSame('Marc Exemple', $bench->detenteur);
        $deadlift = Record::where('mouvement', 'deadlift')->firstOrFail();
        $this->assertSame(['national', 'F', 190.5, '2024-06-01'], [$deadlift->niveau, $deadlift->sexe, (float) $deadlift->charge, $deadlift->date->toDateString()]);

        $this->actingAs($this->owner)->get('/admin/records?mouvement=deadlift')->assertSee('Jeanne Exemple')->assertDontSee('Marc Exemple');

        $this->actingAs(User::factory()->create())->delete("/admin/records/{$bench->id}")->assertNotFound();
        $this->actingAs($this->owner)->delete("/admin/records/{$bench->id}")->assertSessionHas('success');
        $this->assertSame(1, Record::count());

        $this->actingAs($this->owner)->post('/admin/records/import', [
            'fichier' => UploadedFile::fake()->createWithContent('records.csv', "nom;charge\nx;1"),
        ])->assertSessionHas('error', fn ($m) => str_contains($m, 'Colonnes manquantes'));
    }

    public function test_the_competition_form_sets_the_records_level(): void
    {
        $this->actingAs($this->owner)->get("/admin/competitions/{$this->competition->id}/edit")->assertSee('niveau_records', false);
    }
}
