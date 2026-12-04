<?php

namespace Tests\Feature;

use App\Models\Athlete;
use App\Models\Competition;
use App\Models\Record;
use App\Models\User;
use App\Services\GeneralRankingService;
use App\Services\IpfRankingService;
use App\Services\OpenPowerliftingExportService;
use App\Services\RankingService;
use App\Services\RecordService;
use App\Services\ResultSheetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * « Hors match », ticked at the weigh-in: the athlete lifts, is listed with
 * the result, but is never ranked and cannot beat a record.
 */
class OutOfCompetitionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Competition $competition;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();
        $this->admin = User::factory()->create();
    }

    private function open(string $format): void
    {
        $this->competition = Competition::factory()->create(['user_id' => $this->admin->id, 'format' => $format, 'statut' => 'en_cours', 'date' => '2027-03-14'])->fresh();
        $this->actingAs($this->admin)->post("/admin/competitions/{$this->competition->id}/entrer");
    }

    private function lifter(string $nom, bool $horsMatch, float $total = 0): Athlete
    {
        $weight = $this->competition->weightCategories()->firstOrCreate(['sexe' => 'M', 'nom' => '-93 kg'], ['poids_min' => 83.01, 'poids_max' => 93, 'ordre' => 0]);
        $age = $this->competition->ageCategories()->firstOrCreate(['nom' => 'Senior'], ['age_min' => 24, 'age_max' => 39, 'ordre' => 0]);
        $athlete = Athlete::factory()->create([
            'competition_id' => $this->competition->id, 'prenom' => 'X', 'nom' => $nom, 'sexe' => 'M', 'poids' => 90, 'date_naissance' => '1995-01-01',
            'weight_category_id' => $weight->id, 'age_category_id' => $age->id, 'statut' => 'termine', 'hors_match' => $horsMatch,
        ] + ($this->competition->isIpf() ? ['bar_id' => null] : []));

        if ($this->competition->isIpf()) {
            foreach (['squat' => $total * .35, 'bench' => $total * .25, 'deadlift' => $total * .4] as $lift => $charge) {
                $athlete->attempts()->create(['mouvement' => $lift, 'numero' => 1, 'charge' => $charge, 'statut' => 'valide', 'decide_le' => now()]);
            }
        } else {
            $athlete->passages()->create(['repetitions' => (int) $total, 'statut' => 'termine']);
        }

        return $athlete;
    }

    public function test_the_box_is_ticked_at_the_weigh_in(): void
    {
        $this->open('max_reps');
        $athlete = $this->lifter('Etranger', false, 10);

        $this->actingAs($this->admin)->get('/admin/pesee')->assertOk()->assertSee('Hors match')->assertSee('data-field="hors_match"', false);
        $this->actingAs($this->admin)->patchJson("/admin/pesee/{$athlete->id}", ['hors_match' => true, 'hors_match_motif' => 'nationalite'])
            ->assertOk()->assertJsonPath('hors_match', true)->assertJsonPath('hors_match_motif', 'nationalite');
        $this->actingAs($this->admin)->get('/admin/athletes')->assertSee('Hors match (Nationalité)');

        // Unticked: the reason goes too.
        $this->actingAs($this->admin)->patchJson("/admin/pesee/{$athlete->id}", ['hors_match' => false, 'hors_match_motif' => 'nationalite'])->assertOk();
        $this->assertSame([false, null], [$athlete->fresh()->hors_match, $athlete->fresh()->hors_match_motif]);
        $this->actingAs($this->admin)->patchJson("/admin/pesee/{$athlete->id}", ['hors_match' => true, 'hors_match_motif' => 'inconnu'])->assertUnprocessable();
    }

    public function test_max_reps_lists_without_ranking(): void
    {
        $this->open('max_reps');
        $this->lifter('Fort', true, 30);
        $this->lifter('Moyen', false, 20);
        $this->lifter('Faible', false, 10);

        $group = collect(app(RankingService::class)->serialize(app(RankingService::class)->rankingForCompetition($this->competition)))->first();
        $this->assertSame([['Moyen', 1, false], ['Faible', 2, false], ['Fort', null, true]],
            array_map(fn ($a) => [$a['nom'], $a['rank'], $a['hors_match']], $group['athletes']));

        $general = collect(app(GeneralRankingService::class)->serialize(app(GeneralRankingService::class)->ranking($this->competition)));
        $this->assertSame([1, 2, null], $general->pluck('rank')->all());
        $this->assertTrue($general->last()['hors_match']);
    }

    public function test_ipf_lists_without_ranking_nor_best_lifter_nor_record(): void
    {
        $this->open('force_3');
        $guest = $this->lifter('Invite', true, 800);
        $this->lifter('Local', false, 600);
        Record::create(['user_id' => $this->admin->id, 'niveau' => 'regional', 'sexe' => 'M', 'categorie_poids' => '-93 kg',
            'categorie_age' => 'Senior', 'mouvement' => 'squat', 'charge' => 100]);

        $data = app(IpfRankingService::class)->serialize($this->competition);
        $rows = $data['categories'][0]['athletes'];
        $this->assertSame([['Local', 1], ['Invite', null]], array_map(fn ($a) => [$a['nom'], $a['rank']], $rows));
        $this->assertTrue($rows[1]['hors_match']);
        $this->assertSame(['Local'], array_column($data['meilleurs_athletes']['M'], 'nom'));

        // No record for a « hors match » lifter.
        $this->assertCount(0, app(RecordService::class)->threatened($guest->attempts()->where('mouvement', 'squat')->first(), 300));

        // Result sheet « HM », OpenPowerlifting « G » (guest).
        $sheet = app(ResultSheetService::class)->build($this->competition);
        $this->assertSame(['1', 'HM'], array_map(fn ($row) => (string) $row[0], $sheet['sections'][0]['lignes']));
        $entries = app(OpenPowerliftingExportService::class)->entries($this->competition);
        $this->assertSame(['1', 'G'], [$entries[1][0], $entries[2][0]]);
    }
}
