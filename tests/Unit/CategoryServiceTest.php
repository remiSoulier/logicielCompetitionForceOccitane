<?php

namespace Tests\Unit;

use App\Exceptions\DomainActionException;
use App\Models\Competition;
use App\Services\CategoryService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryServiceTest extends TestCase
{
    use RefreshDatabase;

    private CategoryService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new CategoryService();
    }

    private function makeCompetition(string $date = '2026-09-26'): Competition
    {
        return Competition::factory()->create(['date' => $date]);
    }

    public function test_it_detects_the_matching_weight_category(): void
    {
        $competition = $this->makeCompetition();
        $competition->weightCategories()->create(['sexe' => 'M', 'nom' => '-100 kg', 'poids_min' => null, 'poids_max' => 100, 'ordre' => 0]);
        $plusHundred = $competition->weightCategories()->create(['sexe' => 'M', 'nom' => '+100 kg', 'poids_min' => 100.01, 'poids_max' => null, 'ordre' => 1]);

        $result = $this->service->getWeightCategory(104.2, 'M', $competition);

        $this->assertTrue($result->is($plusHundred));
    }

    public function test_it_only_matches_weight_categories_for_the_given_sex(): void
    {
        $competition = $this->makeCompetition();
        $competition->weightCategories()->create(['sexe' => 'F', 'nom' => '+100 kg', 'poids_min' => 100.01, 'poids_max' => null, 'ordre' => 0]);
        // No men's category defined for this weight.

        $this->expectException(DomainActionException::class);

        $this->service->getWeightCategory(104.2, 'M', $competition);
    }

    public function test_it_throws_when_no_weight_category_matches(): void
    {
        $competition = $this->makeCompetition();
        $competition->weightCategories()->create(['sexe' => 'M', 'nom' => '-70 kg', 'poids_min' => null, 'poids_max' => 70, 'ordre' => 0]);

        $this->expectException(DomainActionException::class);

        $this->service->getWeightCategory(150, 'M', $competition);
    }

    public function test_it_throws_when_weight_categories_overlap_ambiguously(): void
    {
        $competition = $this->makeCompetition();
        $competition->weightCategories()->create(['sexe' => 'M', 'nom' => '-100 kg', 'poids_min' => null, 'poids_max' => 100, 'ordre' => 0]);
        $competition->weightCategories()->create(['sexe' => 'M', 'nom' => '-105 kg', 'poids_min' => null, 'poids_max' => 105, 'ordre' => 1]);

        $this->expectException(DomainActionException::class);

        $this->service->getWeightCategory(90, 'M', $competition);
    }

    public function test_it_calculates_age_at_the_competition_date_not_today(): void
    {
        $competition = $this->makeCompetition('2026-09-26');
        $competition->ageCategories()->create(['nom' => 'Junior', 'age_min' => 18, 'age_max' => 23, 'ordre' => 0]);

        // Born 2006-03-10: turns 20 on 2026-03-10, well before the 2026-09-26 competition.
        $category = $this->service->getAgeCategory(Carbon::parse('2006-03-10'), $competition);

        $this->assertSame('Junior', $category->nom);
    }

    public function test_age_is_the_age_reached_in_the_competition_year(): void
    {
        // Competition in March: the athlete turns 24 only in December, but
        // the FFForce rule makes them 24, so Senior, for the whole of 2026.
        $competition = $this->makeCompetition('2026-03-01');
        $competition->ageCategories()->create(['nom' => 'Junior', 'age_min' => 14, 'age_max' => 23, 'ordre' => 0]);
        $competition->ageCategories()->create(['nom' => 'Senior', 'age_min' => 24, 'age_max' => 39, 'ordre' => 1]);

        $birth = Carbon::parse('2002-12-20');

        $this->assertSame(24, CategoryService::ageInCompetitionYear($birth, $competition));
        $this->assertSame('Senior', $this->service->getAgeCategory($birth, $competition)->nom);
        // Same person in a 2025 competition: 23 for the whole year, even on 31/12.
        $this->assertSame(23, CategoryService::ageInCompetitionYear($birth, $this->makeCompetition('2025-12-31')));
    }

    public function test_it_throws_when_no_age_category_matches(): void
    {
        $competition = $this->makeCompetition();
        $competition->ageCategories()->create(['nom' => 'Junior', 'age_min' => 18, 'age_max' => 23, 'ordre' => 0]);

        $this->expectException(DomainActionException::class);

        $this->service->getAgeCategory(Carbon::parse('1970-01-01'), $competition);
    }

    public function test_it_detects_weight_and_age_categories_together(): void
    {
        $competition = $this->makeCompetition('2026-09-26');
        $weight = $competition->weightCategories()->create(['sexe' => 'M', 'nom' => '+100 kg', 'poids_min' => 100, 'poids_max' => null, 'ordre' => 0]);
        $age = $competition->ageCategories()->create(['nom' => 'Junior', 'age_min' => 18, 'age_max' => 23, 'ordre' => 0]);

        $result = $this->service->tryDetectCategory(104.2, 'M', Carbon::parse('2006-03-10'), $competition);

        $this->assertTrue($result['weight_category']->is($weight));
        $this->assertTrue($result['age_category']->is($age));
        $this->assertSame([], $result['messages']);
    }

    public function test_a_missing_weight_category_does_not_prevent_age_detection(): void
    {
        $competition = $this->makeCompetition('2026-09-26');
        $competition->weightCategories()->create(['sexe' => 'M', 'nom' => '-70 kg', 'poids_min' => null, 'poids_max' => 70, 'ordre' => 0]);
        $age = $competition->ageCategories()->create(['nom' => 'Junior', 'age_min' => 18, 'age_max' => 23, 'ordre' => 0]);

        $result = $this->service->tryDetectCategory(104.2, 'M', Carbon::parse('2006-03-10'), $competition);

        $this->assertNull($result['weight_category']);
        $this->assertTrue($result['age_category']->is($age));
        $this->assertCount(1, $result['messages']);
    }

    public function test_weight_categories_are_listed_women_first_from_lightest_to_heaviest(): void
    {
        $competition = $this->makeCompetition();
        // Created in a messy order on purpose.
        $competition->weightCategories()->create(['sexe' => 'M', 'nom' => '+120 kg', 'poids_min' => 120.01, 'poids_max' => null, 'ordre' => 0]);
        $competition->weightCategories()->create(['sexe' => 'F', 'nom' => '-63 kg', 'poids_min' => 57.01, 'poids_max' => 63, 'ordre' => 5]);
        $competition->weightCategories()->create(['sexe' => 'M', 'nom' => '-59 kg', 'poids_min' => null, 'poids_max' => 59, 'ordre' => 9]);
        $competition->weightCategories()->create(['sexe' => 'F', 'nom' => '+84 kg', 'poids_min' => 84.01, 'poids_max' => null, 'ordre' => 1]);
        $competition->weightCategories()->create(['sexe' => 'F', 'nom' => '-47 kg', 'poids_min' => null, 'poids_max' => 47, 'ordre' => 7]);

        $this->assertSame(
            ['Femmes -47 kg', 'Femmes -63 kg', 'Femmes +84 kg', 'Hommes -59 kg', 'Hommes +120 kg'],
            $competition->weightCategories()->ordered()->get()->map->displayName()->all()
        );
    }
}
