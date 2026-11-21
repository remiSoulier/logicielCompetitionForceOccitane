<?php

namespace Tests\Feature;

use App\Models\Athlete;
use App\Models\Competition;
use App\Services\OnlineRankingPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The Mac sends the ranking to the online page; the competition never
 * depends on it.
 */
class OnlineRankingTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://classement.example.test/api/classement';

    private Athlete $athlete;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.classement_en_ligne' => ['url' => self::URL, 'token' => 'cle-de-test']]);

        $competition = Competition::factory()->create(['statut' => 'en_cours', 'nom' => 'Challenge 100 kg']);
        $this->athlete = Athlete::factory()->create([
            'competition_id' => $competition->id, 'sexe' => 'F', 'prenom' => 'Léa', 'nom' => 'Garcia',
            'date_naissance' => '1995-04-15', 'statut' => 'termine',
            'weight_category_id' => $competition->weightCategories()->create(['sexe' => 'F', 'nom' => '-63 kg', 'ordre' => 0])->id,
            'age_category_id' => $competition->ageCategories()->create(['nom' => 'Senior', 'ordre' => 0])->id,
        ]);
        $this->athlete->passages()->create(['repetitions' => 12, 'statut' => 'termine']);
    }

    public function test_the_ranking_is_sent_with_the_key_and_without_personal_details(): void
    {
        Http::fake([self::URL => Http::response(['ok' => true])]);

        $this->assertSame('publie', app(OnlineRankingPublisher::class)->tick());

        Http::assertSent(function (Request $request) {
            $body = $request->body();

            return $request->method() === 'POST'
                && $request->hasHeader('Authorization', 'Bearer cle-de-test')
                && $request['competition']['nom'] === 'Challenge 100 kg'
                && $request['groups'][0]['athletes'][0]['nom_complet'] === 'Léa Garcia'
                && $request['groups'][0]['athletes'][0]['repetitions'] === 12
                && filled($request['publie_le'])
                && ! str_contains($body, '1995') && ! str_contains($body, 'poids');
        });
    }

    public function test_it_sends_every_passage_group_with_the_athletes_still_to_come(): void
    {
        Http::fake([self::URL => Http::response(['ok' => true])]);
        $group = $this->athlete->competition->passageGroups()->create(['nom' => 'Groupe 1', 'ordre' => 1]);
        $this->athlete->update(['passage_group_id' => $group->id]);
        Athlete::factory()->create([
            'competition_id' => $this->athlete->competition_id, 'sexe' => 'M', 'prenom' => 'Tom', 'nom' => 'Arnal',
            'passage_group_id' => $group->id, 'statut' => 'a_venir',
        ]);

        app(OnlineRankingPublisher::class)->tick();

        Http::assertSent(function (Request $request) {
            $groups = $request['passage_groupes'];

            return count($groups) === 1
                && $groups[0]['nom'] === 'Groupe 1'
                && $groups[0]['ordre'] === 0
                && collect($groups[0]['athletes'])->pluck('statut', 'nom')->sortKeys()->all() === ['Arnal' => 'a_venir', 'Garcia' => 'termine']
                // The ranking entry points to the same group.
                && $request['general'][0]['groupe_ordre'] === 0;
        });
    }

    public function test_it_sends_again_only_when_the_ranking_changes_or_every_minute(): void
    {
        Http::fake([self::URL => Http::response(['ok' => true])]);
        $publisher = app(OnlineRankingPublisher::class);

        $this->assertSame('publie', $publisher->tick());
        $this->assertSame('inchange', $publisher->tick());

        $this->athlete->passages()->first()->update(['repetitions' => 13]);
        $this->assertSame('publie', $publisher->tick());

        $this->travel(OnlineRankingPublisher::HEARTBEAT_SECONDS + 1)->seconds();
        $this->assertSame('maintenu', $publisher->tick());

        Http::assertSentCount(3);
    }

    public function test_without_internet_it_fails_quietly_and_retries(): void
    {
        Http::fakeSequence(self::URL)
            ->pushFailedConnection()
            ->push(['ok' => true]);
        $publisher = app(OnlineRankingPublisher::class);

        $this->assertStringStartsWith('echec', $publisher->tick());
        $this->assertSame('publie', $publisher->tick());
    }

    public function test_a_refused_key_is_a_failure(): void
    {
        Http::fake([self::URL => Http::response(['message' => 'Clé refusée'], 401)]);

        $this->assertStringStartsWith('echec', app(OnlineRankingPublisher::class)->tick());
    }

    public function test_the_command_refuses_to_run_without_configuration(): void
    {
        config(['services.classement_en_ligne' => ['url' => null, 'token' => null]]);

        $this->artisan('fo:publier-classement')->assertFailed();
    }

    public function test_the_command_publishes_once_and_can_empty_the_page(): void
    {
        Http::fake([self::URL => Http::response(['ok' => true])]);

        $this->artisan('fo:publier-classement')->expectsOutputToContain('publie')->assertSuccessful();
        $this->artisan('fo:publier-classement', ['--vider' => true])->expectsOutputToContain('vidée')->assertSuccessful();

        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE');
    }

    public function test_purging_the_personal_data_empties_the_online_page(): void
    {
        Http::fake([self::URL => Http::response(['ok' => true])]);
        $competition = $this->athlete->competition;
        $competition->update(['statut' => 'terminee']);

        $this->artisan('fo:purger-donnees', ['competition' => $competition->id])
            ->expectsConfirmation("« {$competition->nom} » : anonymiser 1 athlète(s) (noms, clubs, jour et mois de naissance ; résultats conservés) ? C'est irréversible.", 'yes')
            ->expectsOutputToContain('Page de classement en ligne vidée')
            ->assertSuccessful();

        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE');
    }
}
