<?php

namespace Tests\Unit;

use App\Models\AgeCategory;
use App\Models\Athlete;
use App\Models\Bar;
use App\Models\Competition;
use App\Models\WeightCategory;
use App\Services\RankingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RankingServiceTest extends TestCase
{
    use RefreshDatabase;

    private Competition $competition;

    private WeightCategory $weight;

    private AgeCategory $junior;

    private Bar $bar100;

    protected function setUp(): void
    {
        parent::setUp();

        $this->competition = Competition::factory()->create();
        $this->weight = $this->competition->weightCategories()->create(['sexe' => 'M', 'nom' => '+100 kg', 'ordre' => 0]);
        $this->junior = $this->competition->ageCategories()->create(['nom' => 'Junior', 'ordre' => 0]);
        $this->bar100 = $this->competition->bars()->create(['sexe' => 'M', 'charge' => 100]);
    }

    private function athlete(array $attributes = [], ?int $repetitions = null, string $passageStatut = 'termine'): Athlete
    {
        $athlete = Athlete::factory()->create(array_merge([
            'competition_id' => $this->competition->id,
            'sexe' => 'M',
            'weight_category_id' => $this->weight->id,
            'age_category_id' => $this->junior->id,
            'bar_id' => $this->bar100->id,
            'statut' => 'termine',
        ], $attributes));

        if ($repetitions !== null) {
            $athlete->passages()->create(['repetitions' => $repetitions, 'statut' => $passageStatut]);
        }

        return $athlete;
    }

    private function ranking(array $filters = [])
    {
        return (new RankingService)->rankingForCompetition($this->competition->fresh(), $filters);
    }

    public function test_it_ranks_athletes_by_repetitions_descending_within_a_group(): void
    {
        $a = $this->athlete([], 27);
        $b = $this->athlete([], 30);

        $groups = $this->ranking();

        $this->assertCount(1, $groups);
        $ranked = $groups->first()['athletes'];
        $this->assertSame($b->id, $ranked[0]['athlete']->id);
        $this->assertSame(1, $ranked[0]['rank']);
        $this->assertSame($a->id, $ranked[1]['athlete']->id);
        $this->assertSame(2, $ranked[1]['rank']);
    }

    public function test_tied_athletes_share_the_same_rank(): void
    {
        $this->athlete([], 25);
        $this->athlete([], 25);
        $this->athlete([], 20);

        $ranked = $this->ranking()->first()['athletes'];

        $this->assertSame(1, $ranked[0]['rank']);
        $this->assertSame(1, $ranked[1]['rank']);
        // Third place is 3, not 2: competition ranking skips ranks after a tie.
        $this->assertSame(3, $ranked[2]['rank']);
    }

    public function test_athletes_are_grouped_by_bar_and_by_bodyweight_all_ages_together(): void
    {
        $bar80 = $this->competition->bars()->create(['sexe' => 'M', 'charge' => 80]);
        $senior = $this->competition->ageCategories()->create(['nom' => 'Senior', 'ordre' => 1]);
        $lighter = $this->competition->weightCategories()->create(['sexe' => 'M', 'nom' => '-83 kg', 'ordre' => 1, 'poids_max' => 83]);

        $this->athlete([], 20);                                    // 100 kg, +100 kg, Junior
        $this->athlete(['age_category_id' => $senior->id], 30);    // 100 kg, +100 kg, Senior (same group)
        $this->athlete(['bar_id' => $bar80->id], 40);              // 80 kg, +100 kg
        $this->athlete(['weight_category_id' => $lighter->id], 25); // 100 kg, -83 kg

        $groups = $this->ranking();

        $this->assertCount(3, $groups);
        // Sorted by bar charge, then weight category.
        $this->assertSame($bar80->id, $groups[0]['bar']->id);
        $this->assertSame([$this->bar100->id, $lighter->id], [$groups[1]['bar']->id, $groups[1]['weight_category']->id]);
        $this->assertSame([$this->bar100->id, $this->weight->id], [$groups[2]['bar']->id, $groups[2]['weight_category']->id]);
        // Junior and Senior share one podium.
        $this->assertCount(2, $groups[2]['athletes']);
        $this->assertSame([1, 2], collect($groups[2]['athletes'])->pluck('rank')->all());
        $this->assertSame(1, $groups[0]['athletes'][0]['rank']);
    }

    public function test_ranking_can_be_filtered_by_bar(): void
    {
        $bar110 = $this->competition->bars()->create(['sexe' => 'M', 'charge' => 110]);
        $this->athlete([], 10);
        $this->athlete(['bar_id' => $bar110->id], 10);

        $groups = $this->ranking(['bar_id' => $bar110->id]);

        $this->assertCount(1, $groups);
        $this->assertSame($bar110->id, $groups->first()['bar']->id);
    }

    public function test_athletes_without_a_result_do_not_shift_the_ranks(): void
    {
        $this->athlete(['statut' => 'en_cours'], 40, 'en_cours');
        $this->athlete(['statut' => 'a_venir']);
        $done = $this->athlete([], 20);
        $zero = $this->athlete([], 0);

        $ranked = $this->ranking()->first()['athletes'];

        $this->assertSame($done->id, $ranked[0]['athlete']->id);
        $this->assertSame(1, $ranked[0]['rank']);
        $this->assertSame($zero->id, $ranked[1]['athlete']->id);
        $this->assertSame(2, $ranked[1]['rank']);
        $this->assertNull($ranked[2]['rank']);
        $this->assertNull($ranked[3]['rank']);
    }

    public function test_athletes_missing_a_category_are_left_out(): void
    {
        $this->athlete([], 20);
        $this->athlete(['weight_category_id' => null], 35);

        $groups = $this->ranking();

        $this->assertCount(1, $groups);
        $this->assertCount(1, $groups->first()['athletes']);
    }

    public function test_women_are_ranked_before_men_and_can_be_filtered(): void
    {
        $womenWeight = $this->competition->weightCategories()->create(['sexe' => 'F', 'nom' => '-63 kg', 'ordre' => 0]);
        $womenBar = $this->competition->bars()->create(['sexe' => 'F', 'charge' => 50]);
        $this->athlete([], 20);
        $this->athlete(['sexe' => 'F', 'weight_category_id' => $womenWeight->id, 'bar_id' => $womenBar->id], 30);

        $groups = $this->ranking();
        $this->assertSame(['F', 'M'], $groups->pluck('bar.sexe')->all());

        $this->assertSame(['M'], $this->ranking(['sexe' => 'M'])->pluck('bar.sexe')->all());
    }
}
