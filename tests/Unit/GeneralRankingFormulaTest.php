<?php

namespace Tests\Unit;

use App\Services\GeneralRankingService as General;
use PHPUnit\Framework\TestCase;

class GeneralRankingFormulaTest extends TestCase
{
    public function test_the_club_example_a_man_of_95_kg_doing_37_reps_at_100_kg(): void
    {
        $this->assertEqualsWithDelta(191.74, General::estimatedOneRepMax(100, 37), 0.01);
        $this->assertEqualsWithDelta(90.03, General::index(100, 37, 95, 'M'), 0.01);
    }

    public function test_the_ipf_reference_case_for_women_classic_bench(): void
    {
        // Femme de 70,5 kg, 122,5 kg au développé couché classique : 96,78 points GL.
        $this->assertEqualsWithDelta(96.78, General::glPoints(122.5, 70.5, 'F'), 0.01);
    }

    public function test_no_repetition_gives_zero_and_no_bodyweight_gives_no_index(): void
    {
        $this->assertSame(0.0, General::estimatedOneRepMax(100, 0));
        $this->assertSame(0.0, General::index(100, 0, 95, 'M'));
        $this->assertNull(General::index(100, 12, null, 'M'));
    }

    public function test_more_repetitions_or_a_lighter_athlete_give_a_higher_index(): void
    {
        $this->assertGreaterThan(General::index(100, 20, 95, 'M'), General::index(100, 21, 95, 'M'));
        $this->assertGreaterThan(General::index(100, 20, 95, 'M'), General::index(100, 20, 80, 'M'));
    }
}
