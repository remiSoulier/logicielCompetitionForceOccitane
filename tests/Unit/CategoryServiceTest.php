<?php

namespace Tests\Unit;

use App\Exceptions\DomainActionException;
use App\Models\Athlete;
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

    public function test_it_throws_when_no_age_category_matches(): void
    {
        $competition = $this->makeCompetition();
        $competition->ageCategories()->create(['nom' => 'Junior', 'age_min' => 18, 'age_max' => 23, 'ordre' => 0]);

        $this->expectException(DomainActionException::class);

        $this->service->getAgeCategory(Carbon::parse('1970-01-01'), $competition);
    }

    public function test_it_resolves_the_full_competition_category_for_an_athlete(): void
    {
        $competition = $this->makeCompetition('2026-09-26');
        $weight = $competition->weightCategories()->create(['sexe' => 'M', 'nom' => '+100 kg', 'poids_min' => 100, 'poids_max' => null, 'ordre' => 0]);
        $age = $competition->ageCategories()->create(['nom' => 'Junior', 'age_min' => 18, 'age_max' => 23, 'ordre' => 0]);
        $competitionCategory = $competition->competitionCategories()->create([
            'weight_category_id' => $weight->id,
            'age_category_id' => $age->id,
            'charge' => 100,
            'ordre' => 0,
        ]);

        $athlete = Athlete::factory()->make([
            'competition_id' => $competition->id,
            'sexe' => 'M',
            'poids' => 104.2,
            'date_naissance' => '2006-03-10',
        ]);
        $athlete->setRelation('competition', $competition);

        $result = $this->service->getCompetitionCategory($athlete);

        $this->assertTrue($result->is($competitionCategory));
    }

    public function test_it_throws_when_the_matching_combination_has_no_competition_category(): void
    {
        $competition = $this->makeCompetition('2026-09-26');
        $competition->weightCategories()->create(['sexe' => 'M', 'nom' => '+100 kg', 'poids_min' => 100, 'poids_max' => null, 'ordre' => 0]);
        $competition->ageCategories()->create(['nom' => 'Junior', 'age_min' => 18, 'age_max' => 23, 'ordre' => 0]);
        // No competition_categories row created for this weight/age combo.

        $athlete = Athlete::factory()->make([
            'competition_id' => $competition->id,
            'sexe' => 'M',
            'poids' => 104.2,
            'date_naissance' => '2006-03-10',
        ]);
        $athlete->setRelation('competition', $competition);

        $this->expectException(DomainActionException::class);

        $this->service->getCompetitionCategory($athlete);
    }
}
