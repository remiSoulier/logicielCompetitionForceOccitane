<?php

namespace Tests\Feature;

use App\Models\Athlete;
use App\Models\Competition;
use App\Models\User;
use App\Services\IpfRankingService;
use App\Services\OnlineRankingPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * IPF rankings: by weight × age category on the total (ties: lighter
 * bodyweight), athletes without a total apart, best lifter in GL points.
 */
class IpfRankingTest extends TestCase
{
    use RefreshDatabase;

    private Competition $competition;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();
    }

    private function competition(string $format = 'force_3'): void
    {
        $this->competition = Competition::factory()->create(['format' => $format, 'statut' => 'en_cours', 'date' => '2027-03-14'])->fresh();
        session(['current_competition_id' => $this->competition->id]);
    }

    /**
     * An athlete with their attempts: lift => [[charge, statut], …].
     */
    private function athlete(string $nom, string $sexe, float $poids, string $categorie, array $lifts): Athlete
    {
        $weight = $this->competition->weightCategories()->firstOrCreate(
            ['sexe' => $sexe, 'nom' => $categorie],
            ['poids_min' => 0, 'poids_max' => (float) trim($categorie, '-+ kg'), 'ordre' => 0],
        );
        $age = $this->competition->ageCategories()->firstOrCreate(['nom' => 'Senior'], ['age_min' => 24, 'age_max' => 39, 'ordre' => 0]);

        $athlete = Athlete::factory()->create([
            'competition_id' => $this->competition->id, 'nom' => $nom, 'prenom' => 'X', 'sexe' => $sexe, 'poids' => $poids,
            'bar_id' => null, 'weight_category_id' => $weight->id, 'age_category_id' => $age->id, 'statut' => 'a_venir',
        ]);

        foreach ($lifts as $lift => $attempts) {
            foreach ($attempts as $i => [$charge, $statut]) {
                $athlete->attempts()->create([
                    'mouvement' => $lift, 'numero' => $i + 1, 'charge' => $charge, 'statut' => $statut,
                    'decide_le' => in_array($statut, ['valide', 'refuse'], true) ? now()->addMinutes($i) : null,
                ]);
            }
        }

        return $athlete;
    }

    private static function lifts(float $squat, float $bench, float $deadlift): array
    {
        return [
            'squat' => [[$squat, 'valide'], [$squat + 10, 'refuse'], [$squat + 10, 'refuse']],
            'bench' => [[$bench, 'valide'], [$bench + 5, 'refuse'], [$bench + 5, 'refuse']],
            'deadlift' => [[$deadlift, 'valide'], [$deadlift + 10, 'refuse'], [$deadlift + 10, 'refuse']],
        ];
    }

    public function test_gl_points_of_a_classic_total(): void
    {
        // Man 93 kg, 700 kg total: 100 × 700 / (1199.72839 − 1025.18162 × e^(−0.00921 × 93)).
        $this->assertEqualsWithDelta(91.57, IpfRankingService::glPoints(700, 93, 'M', false), 0.01);
        // Woman 63 kg, 400 kg total.
        $this->assertEqualsWithDelta(87.52, IpfRankingService::glPoints(400, 63, 'F', false), 0.01);
        // Bench only: the bench coefficients (woman 70.5 kg, 122.5 kg → 96.78).
        $this->assertEqualsWithDelta(96.78, IpfRankingService::glPoints(122.5, 70.5, 'F', true), 0.01);
    }

    public function test_by_category_on_the_total_lighter_first_on_a_tie_and_bomb_out_apart(): void
    {
        $this->competition();
        $this->athlete('Lourd', 'M', 92.6, '-93 kg', self::lifts(250, 160, 290));   // 700
        $this->athlete('Leger', 'M', 90.1, '-93 kg', self::lifts(250, 160, 290));   // 700, lighter
        $this->athlete('Fort', 'M', 91.0, '-93 kg', self::lifts(260, 170, 300));    // 730
        $this->athlete('Zero', 'M', 92.0, '-93 kg', ['squat' => [[280, 'refuse'], [280, 'refuse'], [280, 'refuse']]] + self::lifts(0, 150, 280));

        $group = app(IpfRankingService::class)->byCategory($this->competition)->first();

        $this->assertSame('Senior — Hommes -93 kg', $group['titre']);
        $this->assertSame(['Fort', 'Leger', 'Lourd', 'Zero'], $group['entries']->map(fn ($e) => $e['athlete']->nom)->all());
        $this->assertSame([1, 2, 3, null], $group['entries']->pluck('rank')->all());
        $this->assertSame(730.0, $group['entries'][0]['total']);
        $this->assertTrue($group['entries'][3]['sans_total']);
    }

    public function test_an_athlete_in_progress_has_no_total_yet_and_is_not_bomb_out(): void
    {
        $this->competition();
        $this->athlete('EnCours', 'F', 62, '-63 kg', ['squat' => [[120, 'valide'], [125, 'a_venir'], [null, 'a_venir']]]);

        $entry = app(IpfRankingService::class)->entries($this->competition)->first();

        $this->assertNull($entry['total']);
        $this->assertFalse($entry['sans_total']);
        $this->assertSame(['squat' => 120.0, 'bench' => null, 'deadlift' => null], $entry['best']);
    }

    public function test_an_athlete_who_withdraws_stays_ranked_with_what_they_achieved(): void
    {
        $this->competition();
        // Withdraws during the bench press: no total, listed « abandon ».
        $abandon = $this->athlete('Abandon', 'F', 62, '-63 kg', [
            'squat' => [[120, 'valide'], [125, 'refuse'], [125, 'valide']],
            'bench' => [[70, 'refuse'], [70, 'a_venir'], [null, 'a_venir']],
            'deadlift' => [[150, 'a_venir'], [null, 'a_venir'], [null, 'a_venir']],
        ]);
        // Withdraws after one good deadlift: keeps the total.
        $keeps = $this->athlete('Garde', 'F', 61, '-63 kg', [
            'squat' => [[110, 'valide'], [null, 'a_venir'], [null, 'a_venir']],
            'bench' => [[60, 'valide'], [null, 'a_venir'], [null, 'a_venir']],
            'deadlift' => [[140, 'valide'], [150, 'a_venir'], [null, 'a_venir']],
        ]);
        // Forfait before the first attempt: not in the ranking.
        $absent = $this->athlete('Absente', 'F', 60, '-63 kg', ['squat' => [[100, 'a_venir']]]);

        foreach ([$abandon, $keeps, $absent] as $athlete) {
            $athlete->update(['statut' => 'forfait']);
        }

        $entries = app(IpfRankingService::class)->byCategory($this->competition)->first()['entries']->keyBy(fn ($e) => $e['athlete']->nom);

        $this->assertSame(['Garde', 'Abandon'], $entries->keys()->all());
        $this->assertSame(310.0, $entries['Garde']['total']);
        $this->assertSame(1, $entries['Garde']['rank']);
        $this->assertTrue($entries['Garde']['termine']);
        $this->assertNull($entries['Abandon']['rank']);
        $this->assertTrue($entries['Abandon']['sans_total']);
        $this->assertTrue($entries['Abandon']['abandon']);
        $this->assertSame(125.0, $entries['Abandon']['best']['squat']);
        // The attempts left are not taken.
        $this->assertSame([['charge' => 70.0, 'statut' => 'refuse'], ['charge' => null, 'statut' => 'non_tente'], ['charge' => null, 'statut' => 'non_tente']], $entries['Abandon']['attempts']['bench']);

        $this->getJson('/api/competition/ranking')->assertOk()->assertJsonPath('ipf.categories.0.athletes.1.abandon', true);
    }

    public function test_the_admin_records_an_abandon_after_a_decided_attempt(): void
    {
        $this->competition();
        $admin = User::factory()->create();
        $this->competition->update(['user_id' => $admin->id]);
        $this->actingAs($admin)->post("/admin/competitions/{$this->competition->id}/entrer");
        $started = $this->athlete('Partie', 'F', 62, '-63 kg', ['squat' => [[120, 'valide'], [125, 'a_venir']]]);
        $this->athlete('Attend', 'F', 60, '-63 kg', ['squat' => [[100, 'a_venir']]]);

        $this->actingAs($admin)->get('/admin/athletes')->assertSee('Abandon de X Partie', false)->assertSee('X Attend forfait', false)->assertDontSee('Abandon de X Attend', false);
        $this->actingAs($admin)->post("/admin/athletes/{$started->id}/forfait")->assertSessionHas('success', fn ($m) => str_starts_with($m, 'Abandon enregistré'));
        $this->assertSame('forfait', $started->fresh()->statut);
    }

    public function test_best_lifter_by_sex_in_gl_points(): void
    {
        $this->competition();
        $this->athlete('Grand', 'M', 120, '+120 kg', self::lifts(300, 200, 320)); // 820 kg, heavy
        $this->athlete('Petit', 'M', 66, '-66 kg', self::lifts(230, 150, 260));   // 640 kg, light
        $this->athlete('Elle', 'F', 63, '-63 kg', self::lifts(150, 85, 165));     // 400 kg

        $best = app(IpfRankingService::class)->bestLifters($this->competition);

        $this->assertSame(['Petit', 'Grand'], $best['M']->map(fn ($e) => $e['athlete']->nom)->all());
        $this->assertSame(1, $best['M'][0]['rank']);
        $this->assertSame(['Elle'], $best['F']->map(fn ($e) => $e['athlete']->nom)->all());
        $this->assertEqualsWithDelta(87.52, $best['F'][0]['gl'], 0.01);
    }

    public function test_bench_only_ranks_the_best_bench_press(): void
    {
        $this->competition('force_bench');
        $this->athlete('A', 'F', 60, '-63 kg', ['bench' => [[80, 'valide'], [85, 'valide'], [90, 'refuse']]]);

        $entry = app(IpfRankingService::class)->entries($this->competition)->first();

        $this->assertSame(85.0, $entry['total']);
        $this->assertEqualsWithDelta(IpfRankingService::glPoints(85, 60, 'F', true), $entry['gl'], 0.01);
    }

    public function test_the_ranking_api_page_and_online_payload_switch_to_ipf(): void
    {
        $this->competition();
        $this->athlete('Fort', 'M', 91.0, '-93 kg', self::lifts(260, 170, 300));

        $this->getJson('/api/competition/ranking')
            ->assertOk()
            ->assertJsonPath('groups', [])
            ->assertJsonPath('ipf.mouvements', ['squat', 'bench', 'deadlift'])
            ->assertJsonPath('ipf.categories.0.athletes.0.total', 730)
            ->assertJsonPath('ipf.categories.0.athletes.0.poids', 91)
            ->assertJsonPath('ipf.categories.0.athletes.0.essais.squat.0', ['charge' => 260, 'statut' => 'valide'])
            ->assertJsonPath('ipf.meilleurs_athletes.M.0.nom', 'Fort');

        $this->followingRedirects()->get('/classement')->assertOk()->assertSee('classement-ipf-root');

        $payload = app(OnlineRankingPublisher::class)->payload($this->competition);
        $this->assertSame([], $payload['groups']);
        $this->assertSame(730.0, $payload['ipf']['categories'][0]['athletes'][0]['total']);
    }
}
