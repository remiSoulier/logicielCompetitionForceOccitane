<?php

namespace Tests\Feature;

use App\Models\Athlete;
use App\Models\Competition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegieApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_reach_the_regie_screen(): void
    {
        $this->get('/regie')->assertRedirect('/acces');
    }

    public function test_guests_cannot_start_a_passage(): void
    {
        $athlete = Athlete::factory()->create();

        $this->postJson('/api/regie/passage/start', ['athlete_id' => $athlete->id])
            ->assertStatus(401);
    }

    public function test_an_authenticated_user_can_run_a_full_passage_through_the_api(): void
    {
        $user = User::factory()->regie()->create();
        $competition = Competition::factory()->create(['statut' => 'en_cours']);
        $athlete = Athlete::factory()->create(['competition_id' => $competition->id, 'statut' => 'a_venir']);

        $this->actingAs($user)
            ->postJson('/api/regie/passage/start', ['athlete_id' => $athlete->id])
            ->assertOk();

        $passage = $athlete->fresh()->currentPassage();
        $this->assertNotNull($passage);

        $this->actingAs($user)
            ->postJson('/api/regie/repetition/increment', ['passage_id' => $passage->id])
            ->assertOk()
            ->assertJson(['repetitions' => 1]);

        $this->actingAs($user)
            ->postJson('/api/regie/repetition/increment', ['passage_id' => $passage->id])
            ->assertOk()
            ->assertJson(['repetitions' => 2]);

        $this->actingAs($user)
            ->postJson('/api/regie/repetition/decrement', ['passage_id' => $passage->id])
            ->assertOk()
            ->assertJson(['repetitions' => 1]);

        $this->actingAs($user)
            ->postJson('/api/regie/passage/finish', ['passage_id' => $passage->id])
            ->assertOk();

        $this->assertSame('termine', $athlete->fresh()->statut);
        $this->assertSame(1, $passage->fresh()->repetitions);
    }

    public function test_starting_two_passages_at_once_returns_a_clean_error(): void
    {
        $user = User::factory()->regie()->create();
        $competition = Competition::factory()->create(['statut' => 'en_cours']);
        $first = Athlete::factory()->create(['competition_id' => $competition->id]);
        $second = Athlete::factory()->create(['competition_id' => $competition->id]);

        $this->actingAs($user)->postJson('/api/regie/passage/start', ['athlete_id' => $first->id])->assertOk();

        $this->actingAs($user)
            ->postJson('/api/regie/passage/start', ['athlete_id' => $second->id])
            ->assertStatus(422)
            ->assertJsonStructure(['message']);
    }

    public function test_the_counter_never_goes_negative_through_the_api(): void
    {
        $user = User::factory()->regie()->create();
        $competition = Competition::factory()->create(['statut' => 'en_cours']);
        $athlete = Athlete::factory()->create(['competition_id' => $competition->id]);

        $this->actingAs($user)->postJson('/api/regie/passage/start', ['athlete_id' => $athlete->id]);
        $passage = $athlete->fresh()->currentPassage();

        $this->actingAs($user)
            ->postJson('/api/regie/repetition/decrement', ['passage_id' => $passage->id])
            ->assertStatus(422);

        $this->assertSame(0, $passage->fresh()->repetitions);
    }
}
