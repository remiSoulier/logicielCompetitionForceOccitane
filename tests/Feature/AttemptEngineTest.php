<?php

namespace Tests\Feature;

use App\Exceptions\DomainActionException;
use App\Models\AgeCategory;
use App\Models\Athlete;
use App\Models\Attempt;
use App\Models\Competition;
use App\Models\PassageGroup;
use App\Models\User;
use App\Models\WeightCategory;
use App\Services\AttemptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * IPF attempt engine: passage order (lift, flight, round, weight, lot),
 * declaration rules, decisions, jury corrections and totals.
 */
class AttemptEngineTest extends TestCase
{
    use RefreshDatabase;

    private Competition $competition;

    private WeightCategory $weight;

    private AgeCategory $age;

    private AttemptService $engine;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();
        $this->engine = app(AttemptService::class);
        $this->setUpCompetition('force_3');
    }

    private function setUpCompetition(string $format): void
    {
        $this->competition = Competition::factory()->create(['format' => $format, 'statut' => 'preparation', 'date' => '2027-03-14'])->fresh();
        $this->weight = $this->competition->weightCategories()->create(['sexe' => 'M', 'nom' => '-93 kg', 'poids_min' => 83.01, 'poids_max' => 93, 'ordre' => 0]);
        $this->age = $this->competition->ageCategories()->create(['nom' => 'Senior', 'age_min' => 24, 'age_max' => 39, 'ordre' => 0]);
        session(['current_competition_id' => $this->competition->id]);
    }

    /** An athlete weighed in, with their first attempts (squat, bench, deadlift). */
    private function athlete(string $nom, int $lot, array $openers, ?PassageGroup $group = null): Athlete
    {
        $athlete = Athlete::factory()->create([
            'competition_id' => $this->competition->id, 'nom' => $nom, 'sexe' => 'M', 'date_naissance' => '1995-04-15',
            'poids' => 90, 'bar_id' => null, 'numero_tirage' => $lot, 'statut' => 'a_venir',
            'weight_category_id' => $this->weight->id, 'age_category_id' => $this->age->id,
            'passage_group_id' => $group?->id,
        ]);

        foreach ($openers as $lift => $charge) {
            $athlete->attempts()->create(['mouvement' => $lift, 'numero' => 1, 'charge' => $charge]);
        }

        return $athlete;
    }

    private function startCompetition(): void
    {
        $this->engine->prepare($this->competition);
        $this->competition->update(['statut' => 'en_cours']);
    }

    private function attempt(Athlete $athlete, string $lift, int $numero): Attempt
    {
        return $athlete->attempts()->where('mouvement', $lift)->where('numero', $numero)->firstOrFail();
    }

    /** Names in the order of the current round, with their weights. */
    private function round(): array
    {
        return $this->engine->queue($this->competition->fresh())['attempts']
            ->map(fn (Attempt $a) => $a->athlete->nom.' '.$a->charge_effective)
            ->all();
    }

    /** The next attempt goes to the platform and is judged. */
    private function lift(bool $good): Attempt
    {
        $attempt = $this->engine->next($this->competition->fresh());
        $this->engine->start($attempt);

        return $this->engine->decide($attempt, $good);
    }

    private function assertRefused(callable $action, string $message): void
    {
        try {
            $action();
            $this->fail('Action acceptée au lieu d\'être refusée.');
        } catch (DomainActionException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
    }

    public function test_a_round_goes_by_weight_then_by_lot_number(): void
    {
        $this->athlete('Xavier', 3, ['squat' => 150]);
        $this->athlete('Yann', 1, ['squat' => 150]);
        $this->athlete('Zoé', 2, ['squat' => 120]);
        $this->startCompetition();

        $queue = $this->engine->queue($this->competition->fresh());
        $this->assertSame('squat', $queue['lift']);
        $this->assertSame(1, $queue['round']);
        $this->assertSame(['Zoé 120', 'Yann 150', 'Xavier 150'], $this->round());
    }

    public function test_undeclared_attempts_take_their_default_weight(): void
    {
        $this->athlete('Xavier', 3, ['squat' => 150]);
        $this->athlete('Yann', 1, ['squat' => 150]);
        $this->athlete('Zoé', 2, ['squat' => 120]);
        $this->startCompetition();

        $this->lift(true);   // Zoé 120
        $this->lift(false);  // Yann 150
        $this->lift(true);   // Xavier 150

        // +2.5 kg after a good lift, the same weight after a failure.
        $this->assertSame(['Zoé 122.5', 'Yann 150', 'Xavier 152.5'], $this->round());
        $this->assertSame(2, $this->engine->queue($this->competition->fresh())['round']);
    }

    public function test_a_declaration_reorders_the_round(): void
    {
        $zoe = $this->athlete('Zoé', 2, ['squat' => 120]);
        $this->athlete('Yann', 1, ['squat' => 150]);
        $this->startCompetition();
        $this->lift(true);
        $this->lift(true);

        $this->engine->declare($this->attempt($zoe, 'squat', 2), 160);

        $this->assertSame(['Yann 152.5', 'Zoé 160'], $this->round());
    }

    public function test_the_weight_rules_of_a_declaration(): void
    {
        $zoe = $this->athlete('Zoé', 1, ['squat' => 120]);
        $yann = $this->athlete('Yann', 2, ['squat' => 150]);
        $this->startCompetition();

        $this->assertRefused(fn () => $this->engine->declare($this->attempt($zoe, 'squat', 2), 130), 'pas encore jugé');

        $this->lift(true);   // Zoé 120 good
        $this->lift(false);  // Yann 150 failed

        $this->assertRefused(fn () => $this->engine->declare($this->attempt($zoe, 'squat', 2), 120), 'au moins 2,5 kg');
        $this->assertRefused(fn () => $this->engine->declare($this->attempt($zoe, 'squat', 2), 123), 'multiple de 2,5 kg');
        $this->assertRefused(fn () => $this->engine->declare($this->attempt($yann, 'squat', 2), 147.5), 'ne peut pas baisser');

        $this->engine->declare($this->attempt($yann, 'squat', 2), 150);
        $this->assertSame(150.0, (float) $this->attempt($yann, 'squat', 2)->charge);
    }

    public function test_second_and_third_attempts_cannot_change_once_declared(): void
    {
        $zoe = $this->athlete('Zoé', 1, ['squat' => 120]);
        $this->startCompetition();
        $this->lift(true);

        $this->engine->declare($this->attempt($zoe, 'squat', 2), 130);
        $this->assertRefused(fn () => $this->engine->declare($this->attempt($zoe, 'squat', 2), 132.5), 'ne peut plus changer');
    }

    public function test_the_third_deadlift_attempt_can_change_twice(): void
    {
        $this->setUpCompetition('force_3');
        $zoe = $this->athlete('Zoé', 1, ['squat' => 100, 'bench' => 60, 'deadlift' => 150]);
        $this->startCompetition();
        foreach (range(1, 8) as $i) {
            $this->lift(true); // squat ×3, bench ×3, deadlift ×2
        }

        $third = $this->attempt($zoe, 'deadlift', 3);
        $this->engine->declare($third, 170);
        $this->engine->declare($third, 167.5);
        $this->engine->declare($third, 172.5);
        $this->assertRefused(fn () => $this->engine->declare($third, 175), 'deux changements');
        $this->assertSame(2, $third->fresh()->changements);
    }

    public function test_a_first_attempt_can_change_until_the_flight_starts_the_lift(): void
    {
        $zoe = $this->athlete('Zoé', 1, ['squat' => 120]);
        $yann = $this->athlete('Yann', 2, ['squat' => 150]);
        $this->startCompetition();

        $this->engine->declare($this->attempt($yann, 'squat', 1), 155);
        $this->assertSame(1, $this->attempt($yann, 'squat', 1)->changements);

        $this->lift(true); // Zoé: the flight has started the squat
        $this->assertRefused(fn () => $this->engine->declare($this->attempt($yann, 'squat', 1), 157.5), 'La vague a commencé');
    }

    public function test_a_declared_third_bench_attempt_is_final(): void
    {
        $this->setUpCompetition('force_bench');
        $zoe = $this->athlete('Zoé', 1, ['bench' => 100]);
        $yann = $this->athlete('Yann', 2, ['bench' => 100]);
        $this->startCompetition();
        foreach (range(1, 4) as $i) {
            $this->lift(true); // rounds 1 and 2: 100, 100, 102.5, 102.5
        }

        $this->engine->declare($this->attempt($zoe, 'bench', 3), 110);
        $this->engine->declare($this->attempt($yann, 'bench', 3), 115);
        $this->lift(true); // Zoé 110

        $this->assertSame(['Yann 115'], $this->round());
        $this->assertRefused(fn () => $this->engine->declare($this->attempt($yann, 'bench', 3), 112.5), 'ne peut plus changer');
    }

    public function test_the_bar_never_goes_down_on_a_deadlift_change(): void
    {
        $this->setUpCompetition('force_3');
        $zoe = $this->athlete('Zoé', 1, ['squat' => 100, 'bench' => 60, 'deadlift' => 150]);
        $yann = $this->athlete('Yann', 2, ['squat' => 100, 'bench' => 60, 'deadlift' => 150]);
        $this->startCompetition();
        foreach (range(1, 16) as $i) {
            $this->lift(true); // squat, bench, deadlift rounds 1 and 2 for both
        }

        $this->engine->declare($this->attempt($zoe, 'deadlift', 3), 170);
        $this->engine->declare($this->attempt($yann, 'deadlift', 3), 180);
        $this->lift(true); // Zoé 170

        $this->assertRefused(fn () => $this->engine->declare($this->attempt($yann, 'deadlift', 3), 165), 'ne redescend pas');
        $this->engine->declare($this->attempt($yann, 'deadlift', 3), 172.5);
        $this->assertSame(['Yann 172.5'], $this->round());
    }

    public function test_flights_lift_their_three_attempts_before_the_next_flight_then_the_next_lift(): void
    {
        $a = PassageGroup::create(['competition_id' => $this->competition->id, 'nom' => 'Vague A', 'ordre' => 1]);
        $b = PassageGroup::create(['competition_id' => $this->competition->id, 'nom' => 'Vague B', 'ordre' => 2]);
        $this->athlete('Alice', 1, ['squat' => 100, 'bench' => 60, 'deadlift' => 120], $a);
        $this->athlete('Bruno', 2, ['squat' => 80, 'bench' => 50, 'deadlift' => 100], $b);
        $this->startCompetition();

        $sequence = [];
        while ($next = $this->engine->next($this->competition->fresh())) {
            $sequence[] = "{$next->athlete->nom} {$next->mouvement} {$next->numero}";
            $this->engine->start($next);
            $this->engine->decide($next, true);
        }

        $this->assertSame([
            'Alice squat 1', 'Alice squat 2', 'Alice squat 3',
            'Bruno squat 1', 'Bruno squat 2', 'Bruno squat 3',
            'Alice bench 1', 'Alice bench 2', 'Alice bench 3',
            'Bruno bench 1', 'Bruno bench 2', 'Bruno bench 3',
            'Alice deadlift 1', 'Alice deadlift 2', 'Alice deadlift 3',
            'Bruno deadlift 1', 'Bruno deadlift 2', 'Bruno deadlift 3',
        ], $sequence);
        $this->assertNull($this->engine->queue($this->competition->fresh()));
    }

    public function test_only_the_next_attempt_can_be_started_and_one_at_a_time(): void
    {
        $zoe = $this->athlete('Zoé', 1, ['squat' => 120]);
        $yann = $this->athlete('Yann', 2, ['squat' => 150]);
        $this->startCompetition();

        $this->assertRefused(fn () => $this->engine->start($this->attempt($yann, 'squat', 1)), 'pas le tour');

        $this->engine->start($this->attempt($zoe, 'squat', 1));
        $this->assertSame($this->attempt($zoe, 'squat', 1)->id, $this->competition->fresh()->platform()->essai_en_cours_id);
        $this->assertSame('en_cours', $zoe->fresh()->statut);
        $this->assertRefused(fn () => $this->engine->start($this->attempt($zoe, 'squat', 1)), 'déjà en cours');

        $this->engine->decide($this->attempt($zoe, 'squat', 1), true);
        $this->assertNull($this->competition->fresh()->platform()->essai_en_cours_id);
        $this->assertSame('a_venir', $zoe->fresh()->statut);
    }

    public function test_totals_and_bomb_out(): void
    {
        $this->setUpCompetition('force_3');
        $alice = $this->athlete('Alice', 1, ['squat' => 100, 'bench' => 60, 'deadlift' => 120]);
        $bruno = $this->athlete('Bruno', 2, ['squat' => 200, 'bench' => 60, 'deadlift' => 120]);
        $this->startCompetition();

        while ($next = $this->engine->next($this->competition->fresh())) {
            $this->engine->start($next);
            // Bruno fails all his squats; Alice misses her third attempts.
            $this->engine->decide($next, ! ($next->athlete->nom === 'Bruno' && $next->mouvement === 'squat') && $next->numero < 3);
        }

        $this->assertSame(['best' => ['squat' => 102.5, 'bench' => 62.5, 'deadlift' => 122.5], 'total' => 287.5, 'termine' => true], $this->engine->results($alice->fresh()));
        $this->assertNull($this->engine->results($bruno->fresh())['total']);
        $this->assertSame('termine', $alice->fresh()->statut);
    }

    public function test_a_jury_correction_clears_a_declaration_below_the_new_minimum(): void
    {
        $zoe = $this->athlete('Zoé', 1, ['squat' => 120]);
        $this->startCompetition();
        $this->lift(false);
        $this->engine->declare($this->attempt($zoe, 'squat', 2), 120);

        $this->engine->correct($this->attempt($zoe, 'squat', 1), true);

        $first = $this->attempt($zoe, 'squat', 1);
        $this->assertSame('valide', $first->statut);
        $this->assertTrue($first->corrige);
        $this->assertNull($this->attempt($zoe, 'squat', 2)->charge);
        $this->assertSame(['Zoé 122.5'], $this->round());
    }

    public function test_bench_only_has_a_single_lift(): void
    {
        $this->setUpCompetition('force_bench');
        $zoe = $this->athlete('Zoé', 1, ['bench' => 80]);
        $this->startCompetition();

        $this->assertSame(3, $zoe->attempts()->count());
        $this->assertSame('bench', $this->engine->queue($this->competition->fresh())['lift']);
    }

    public function test_ipf_categories_are_assigned_to_flights_without_a_bar(): void
    {
        $this->athlete('Zoé', 1, ['squat' => 120]);
        $group = PassageGroup::create(['competition_id' => $this->competition->id, 'nom' => 'Vague A', 'ordre' => 1]);

        $this->actingAs(User::factory()->create())
            ->get('/admin/ordre-passage')->assertOk()->assertSee('Senior — Hommes -93 kg')->assertSee('vagues');

        $this->actingAs(User::factory()->create())
            ->post('/admin/ordre-passage/categories/affecter', ['assignments' => [[
                'passage_group_id' => $group->id, 'bar_id' => '', 'weight_category_id' => $this->weight->id, 'age_category_id' => $this->age->id,
            ]]])
            ->assertSessionHas('success');

        $this->startCompetition();
        $this->assertSame($group->id, $this->engine->queue($this->competition->fresh())['group']->id);
    }
}
