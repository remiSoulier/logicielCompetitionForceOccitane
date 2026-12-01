<?php

namespace Tests\Feature;

use App\Models\Athlete;
use App\Models\Competition;
use App\Models\User;
use App\Services\OnlineRankingPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * General ranking: every finished athlete together, by e1RM × GL index.
 */
class GeneralRankingTest extends TestCase
{
    use RefreshDatabase;

    private Competition $competition;

    protected function setUp(): void
    {
        parent::setUp();
        $this->competition = Competition::factory()->create(['statut' => 'en_cours']);
    }

    private function finished(string $nom, string $sexe, float $charge, int $reps, ?float $poids, string $statut = 'termine'): Athlete
    {
        $bar = $this->competition->bars()->firstOrCreate(['sexe' => $sexe, 'charge' => $charge]);
        $athlete = Athlete::factory()->create([
            'competition_id' => $this->competition->id, 'nom' => $nom, 'sexe' => $sexe,
            'bar_id' => $bar->id, 'poids' => $poids, 'statut' => $statut,
        ]);
        $athlete->passages()->create(['repetitions' => $reps, 'statut' => $statut === 'termine' ? 'termine' : 'en_cours']);

        return $athlete;
    }

    private function general(): array
    {
        return $this->getJson('/api/competition/ranking')->assertOk()->json('general');
    }

    public function test_athletes_of_every_bar_and_sex_are_ranked_by_index(): void
    {
        $this->finished('Homme100', 'M', 100, 37, 95);   // 90,03
        $this->finished('Femme40', 'F', 40, 30, 60);     // 63,09
        $this->finished('Homme150', 'M', 150, 10, 110);  // 88,60
        $this->finished('Attente', 'M', 100, 0, 90, 'a_venir');

        $general = $this->general();

        // Femmes puis hommes ; une barre plus lourde ne suffit pas : c'est l'indice qui classe.
        $this->assertSame(['Femme40', 'Homme100', 'Homme150'], array_column($general, 'nom'));
        $this->assertSame(['F', 'M', 'M'], array_column($general, 'section'));
        $this->assertSame(['Femmes', 'Hommes', 'Hommes'], array_column($general, 'section_titre'));
        $this->assertSame([1, 1, 2], array_column($general, 'rank'));
        $this->assertSame([63.09, 90.03, 88.6], array_column($general, 'indice'));
        $this->assertSame(191.7, $general[1]['e1rm']);
    }

    public function test_equal_indexes_share_a_rank_and_athletes_not_weighed_come_last(): void
    {
        $this->finished('Alpha', 'M', 100, 20, 90);
        $this->finished('Bravo', 'M', 100, 20, 90);
        $this->finished('Charlie', 'M', 100, 10, 90);
        $this->finished('SansPoids', 'M', 100, 40, null);

        $general = $this->general();

        $this->assertSame(['Alpha', 'Bravo', 'Charlie', 'SansPoids'], array_column($general, 'nom'));
        $this->assertSame([1, 1, 3, null], array_column($general, 'rank'));
        $this->assertNull($general[3]['indice']);
    }

    public function test_a_prime_time_group_is_ranked_apart_all_categories_and_sexes_mixed(): void
    {
        $primeTime = $this->competition->passageGroups()->create(['nom' => 'Prime Time', 'ordre' => 2, 'classement_separe' => true]);
        $this->finished('Homme100', 'M', 100, 37, 95);                                    // 90,03
        $this->finished('Femme40', 'F', 40, 30, 60);                                      // 63,09
        $this->finished('StarHomme', 'M', 150, 10, 110)->update(['passage_group_id' => $primeTime->id]);  // 88,60
        $this->finished('StarFemme', 'F', 100, 5, 70)->update(['passage_group_id' => $primeTime->id]);     // 92,38

        $general = $this->general();

        // Prime Time first, everybody together; then women and men of the other groups.
        $this->assertSame(['StarFemme', 'StarHomme', 'Femme40', 'Homme100'], array_column($general, 'nom'));
        $this->assertSame(['Prime Time', 'Prime Time', 'Femmes', 'Hommes'], array_column($general, 'section_titre'));
        $this->assertSame([1, 2, 1, 1], array_column($general, 'rank'));
    }

    public function test_each_athlete_is_also_ranked_within_their_passage_group_all_sexes_mixed(): void
    {
        $first = $this->competition->passageGroups()->create(['nom' => 'Groupe 1', 'ordre' => 1]);
        $second = $this->competition->passageGroups()->create(['nom' => 'Groupe 2', 'ordre' => 2]);
        $this->finished('Homme100', 'M', 100, 37, 95)->update(['passage_group_id' => $first->id]);   // 90,03
        $this->finished('Femme40', 'F', 40, 30, 60)->update(['passage_group_id' => $first->id]);     // 63,09
        $this->finished('StarHomme', 'M', 150, 10, 110)->update(['passage_group_id' => $second->id]); // 88,60
        $this->finished('SansGroupe', 'F', 100, 5, 70);                                              // 92,38

        $byName = collect($this->general())->keyBy('nom');

        $this->assertSame(['Groupe 1', 1, 0], [$byName['Homme100']['groupe'], $byName['Homme100']['rank_groupe'], $byName['Homme100']['groupe_ordre']]);
        $this->assertSame(['Groupe 1', 2, 0], [$byName['Femme40']['groupe'], $byName['Femme40']['rank_groupe'], $byName['Femme40']['groupe_ordre']]);
        $this->assertSame(['Groupe 2', 1, 1], [$byName['StarHomme']['groupe'], $byName['StarHomme']['rank_groupe'], $byName['StarHomme']['groupe_ordre']]);
        $this->assertSame([null, 1, 2], [$byName['SansGroupe']['groupe'], $byName['SansGroupe']['rank_groupe'], $byName['SansGroupe']['groupe_ordre']]);
    }

    public function test_the_admin_switches_the_separate_ranking_of_a_group(): void
    {
        $group = $this->competition->passageGroups()->create(['nom' => 'Groupe 3', 'ordre' => 1]);
        session(['current_competition_id' => $this->competition->id]);
        $admin = User::factory()->create();

        $this->actingAs($admin)->get('/admin/ordre-passage')->assertSee('Classement à part');
        $this->actingAs($admin)->post("/admin/ordre-passage/groupes/{$group->id}/classement-separe")->assertSessionHas('success');
        $this->assertTrue($group->fresh()->classement_separe);

        auth()->logout();
        $this->asRegie($group->competition)->post("/admin/ordre-passage/groupes/{$group->id}/classement-separe")->assertRedirect('/login');
        $this->assertTrue($group->fresh()->classement_separe);
    }

    public function test_the_online_page_gets_the_general_ranking_without_bodyweight(): void
    {
        config(['services.classement_en_ligne' => ['url' => 'https://classement.example.test/api/classement', 'token' => 'cle']]);
        Http::fake(['*' => Http::response(['ok' => true])]);
        $this->finished('Homme100', 'M', 100, 37, 95.4);
        Competition::query()->update(['en_ligne' => true]);

        app(OnlineRankingPublisher::class)->tick();

        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && $request['general'][0]['indice'] === 89.85
            && ! array_key_exists('poids', $request['general'][0])
            && ! str_contains($request->body(), '95.4'));
    }
}
