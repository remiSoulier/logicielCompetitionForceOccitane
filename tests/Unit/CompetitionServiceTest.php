<?php

namespace Tests\Unit;

use App\Exceptions\DomainActionException;
use App\Models\Competition;
use App\Services\CompetitionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class CompetitionServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_competition_in_preparation_can_be_started(): void
    {
        Event::fake();
        $competition = Competition::factory()->create(['statut' => 'preparation']);

        app(CompetitionService::class)->start($competition);

        $this->assertSame('en_cours', $competition->fresh()->statut);
    }

    public function test_a_competition_cannot_be_started_twice(): void
    {
        Event::fake();
        $competition = Competition::factory()->create(['statut' => 'en_cours']);

        $this->expectException(DomainActionException::class);
        app(CompetitionService::class)->start($competition);
    }

    public function test_closing_a_competition_clears_the_current_athlete(): void
    {
        Event::fake();
        $competition = Competition::factory()->create(['statut' => 'en_cours']);

        app(CompetitionService::class)->close($competition);

        $fresh = $competition->fresh();
        $this->assertSame('terminee', $fresh->statut);
        $this->assertNull($fresh->athlete_en_cours_id);
    }

    public function test_an_already_closed_competition_cannot_be_closed_again(): void
    {
        Event::fake();
        $competition = Competition::factory()->create(['statut' => 'terminee']);

        $this->expectException(DomainActionException::class);
        app(CompetitionService::class)->close($competition);
    }
}
