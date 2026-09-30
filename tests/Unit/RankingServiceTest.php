<?php

namespace Tests\Unit;

use App\Models\Athlete;
use App\Models\Competition;
use App\Services\RankingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RankingServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_ranks_athletes_by_repetitions_descending_within_a_category(): void
    {
        $competition = Competition::factory()->create();
        $weight = $competition->weightCategories()->create(['sexe' => 'M', 'nom' => '+100 kg', 'ordre' => 0]);
        $age = $competition->ageCategories()->create(['nom' => 'Junior', 'ordre' => 0]);
        $category = $competition->competitionCategories()->create([
            'weight_category_id' => $weight->id, 'age_category_id' => $age->id, 'charge' => 100, 'ordre' => 0,
        ]);

        $a = Athlete::factory()->create(['competition_id' => $competition->id, 'competition_category_id' => $category->id, 'statut' => 'termine']);
        $a->passages()->create(['repetitions' => 27, 'statut' => 'termine']);

        $b = Athlete::factory()->create(['competition_id' => $competition->id, 'competition_category_id' => $category->id, 'statut' => 'termine']);
        $b->passages()->create(['repetitions' => 30, 'statut' => 'termine']);

        $groups = (new RankingService())->rankingForCompetition($competition->fresh());

        $this->assertCount(1, $groups);
        $ranked = $groups->first()['athletes'];

        $this->assertSame($b->id, $ranked[0]['athlete']->id);
        $this->assertSame(1, $ranked[0]['rank']);
        $this->assertSame($a->id, $ranked[1]['athlete']->id);
        $this->assertSame(2, $ranked[1]['rank']);
    }

    public function test_tied_athletes_share_the_same_rank(): void
    {
        $competition = Competition::factory()->create();
        $weight = $competition->weightCategories()->create(['sexe' => 'M', 'nom' => '+100 kg', 'ordre' => 0]);
        $age = $competition->ageCategories()->create(['nom' => 'Junior', 'ordre' => 0]);
        $category = $competition->competitionCategories()->create([
            'weight_category_id' => $weight->id, 'age_category_id' => $age->id, 'charge' => 100, 'ordre' => 0,
        ]);

        $a = Athlete::factory()->create(['competition_id' => $competition->id, 'competition_category_id' => $category->id, 'statut' => 'termine']);
        $a->passages()->create(['repetitions' => 25, 'statut' => 'termine']);

        $b = Athlete::factory()->create(['competition_id' => $competition->id, 'competition_category_id' => $category->id, 'statut' => 'termine']);
        $b->passages()->create(['repetitions' => 25, 'statut' => 'termine']);

        $c = Athlete::factory()->create(['competition_id' => $competition->id, 'competition_category_id' => $category->id, 'statut' => 'termine']);
        $c->passages()->create(['repetitions' => 20, 'statut' => 'termine']);

        $ranked = (new RankingService())->rankingForCompetition($competition->fresh())->first()['athletes'];

        $this->assertSame(1, $ranked[0]['rank']);
        $this->assertSame(1, $ranked[1]['rank']);
        // Third place is 3, not 2: competition ranking skips ranks after a tie.
        $this->assertSame(3, $ranked[2]['rank']);
    }

    public function test_athletes_are_grouped_by_full_competition_category(): void
    {
        $competition = Competition::factory()->create();
        $weight = $competition->weightCategories()->create(['sexe' => 'M', 'nom' => '+100 kg', 'ordre' => 0]);
        $juniorAge = $competition->ageCategories()->create(['nom' => 'Junior', 'ordre' => 0]);
        $seniorAge = $competition->ageCategories()->create(['nom' => 'Senior', 'ordre' => 1]);

        $juniorCategory = $competition->competitionCategories()->create([
            'weight_category_id' => $weight->id, 'age_category_id' => $juniorAge->id, 'charge' => 100, 'ordre' => 0,
        ]);
        $seniorCategory = $competition->competitionCategories()->create([
            'weight_category_id' => $weight->id, 'age_category_id' => $seniorAge->id, 'charge' => 110, 'ordre' => 1,
        ]);

        Athlete::factory()->create(['competition_id' => $competition->id, 'competition_category_id' => $juniorCategory->id]);
        Athlete::factory()->create(['competition_id' => $competition->id, 'competition_category_id' => $seniorCategory->id]);

        $groups = (new RankingService())->rankingForCompetition($competition->fresh());

        $this->assertCount(2, $groups);
    }

    public function test_ranking_can_be_filtered_by_charge(): void
    {
        $competition = Competition::factory()->create();
        $weight100 = $competition->weightCategories()->create(['sexe' => 'M', 'nom' => '-100 kg', 'ordre' => 0]);
        $weight110 = $competition->weightCategories()->create(['sexe' => 'M', 'nom' => '+100 kg', 'ordre' => 1]);
        $age = $competition->ageCategories()->create(['nom' => 'Junior', 'ordre' => 0]);

        $category100 = $competition->competitionCategories()->create([
            'weight_category_id' => $weight100->id, 'age_category_id' => $age->id, 'charge' => 100, 'ordre' => 0,
        ]);
        $category110 = $competition->competitionCategories()->create([
            'weight_category_id' => $weight110->id, 'age_category_id' => $age->id, 'charge' => 110, 'ordre' => 1,
        ]);

        Athlete::factory()->create(['competition_id' => $competition->id, 'competition_category_id' => $category100->id]);
        Athlete::factory()->create(['competition_id' => $competition->id, 'competition_category_id' => $category110->id]);

        $groups = (new RankingService())->rankingForCompetition($competition->fresh(), ['charge' => 110]);

        $this->assertCount(1, $groups);
        $this->assertSame($category110->id, $groups->first()['competition_category']->id);
    }

    public function test_athletes_without_a_result_do_not_shift_the_ranks(): void
    {
        $competition = Competition::factory()->create();
        $weight = $competition->weightCategories()->create(['sexe' => 'M', 'nom' => '+100 kg', 'ordre' => 0]);
        $age = $competition->ageCategories()->create(['nom' => 'Junior', 'ordre' => 0]);
        $category = $competition->competitionCategories()->create([
            'weight_category_id' => $weight->id, 'age_category_id' => $age->id, 'charge' => 100, 'ordre' => 0,
        ]);

        $live = Athlete::factory()->create(['competition_id' => $competition->id, 'competition_category_id' => $category->id, 'statut' => 'en_cours']);
        $live->passages()->create(['repetitions' => 40, 'statut' => 'en_cours']);

        Athlete::factory()->create(['competition_id' => $competition->id, 'competition_category_id' => $category->id, 'statut' => 'a_venir']);

        $done = Athlete::factory()->create(['competition_id' => $competition->id, 'competition_category_id' => $category->id, 'statut' => 'termine']);
        $done->passages()->create(['repetitions' => 20, 'statut' => 'termine']);

        $zero = Athlete::factory()->create(['competition_id' => $competition->id, 'competition_category_id' => $category->id, 'statut' => 'termine']);
        $zero->passages()->create(['repetitions' => 0, 'statut' => 'termine']);

        $ranked = (new RankingService())->rankingForCompetition($competition->fresh())->first()['athletes'];

        $this->assertSame($done->id, $ranked[0]['athlete']->id);
        $this->assertSame(1, $ranked[0]['rank']);
        $this->assertSame($zero->id, $ranked[1]['athlete']->id);
        $this->assertSame(2, $ranked[1]['rank']);
        $this->assertNull($ranked[2]['rank']);
        $this->assertNull($ranked[3]['rank']);
    }
}
