<?php

namespace Tests\Feature;

use App\Models\Athlete;
use App\Models\Competition;
use App\Models\Platform;
use App\Services\PassageService;
use App\Services\PauseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Platforms (step 1): every competition runs on « Plateau 1 », which holds
 * the passage state (athlete on the platform, attempt clock, break).
 */
class PlatformTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_competition_runs_on_plateau_1(): void
    {
        Event::fake();
        $competition = Competition::factory()->create();

        $this->assertSame(['Plateau 1'], $competition->plateaux()->pluck('nom')->all());
        $this->assertSame($competition->plateaux()->first()->id, $competition->platform()->id);
        // Asked again: no second platform.
        $competition->platform();
        $this->assertSame(1, Platform::where('competition_id', $competition->id)->count());
    }

    public function test_the_passage_state_and_the_break_are_kept_on_the_platform(): void
    {
        Event::fake();
        $competition = Competition::factory()->create(['statut' => 'en_cours', 'format' => 'max_reps']);
        $athlete = Athlete::factory()->create(['competition_id' => $competition->id, 'statut' => 'a_venir']);

        app(PauseService::class)->start($competition, 5, 'Reprise avec le Groupe 2');
        $this->assertSame('en_cours', $competition->fresh()->pauseState()['statut']);
        $this->assertSame('Reprise avec le Groupe 2', $competition->platform()->pause_message);

        // Starting a passage ends the break and puts the athlete on the platform.
        app(PassageService::class)->start($athlete);
        $platform = $competition->platform();
        $this->assertSame($athlete->id, $platform->athlete_en_cours_id);
        $this->assertNull($platform->pause_fin);
        $this->assertSame('aucune', $competition->fresh()->pauseState()['statut']);
    }

    public function test_a_competition_without_platform_gets_one_when_needed(): void
    {
        $competition = Competition::factory()->create();
        Platform::where('competition_id', $competition->id)->delete();

        $this->assertSame('Plateau 1', $competition->platform()->nom);
    }
}
