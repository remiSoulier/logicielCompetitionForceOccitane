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
 * The Mac sends the ranking of each competition published online to its own
 * page (…/c/{code}); the competition never depends on it.
 */
class OnlineRankingTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://classement.example.test/api/classement';

    private Competition $competition;

    private Athlete $athlete;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.classement_en_ligne' => ['url' => self::URL, 'token' => 'cle-de-test']]);

        $this->competition = Competition::factory()->create(['statut' => 'en_cours', 'nom' => 'Challenge 100 kg', 'en_ligne' => true]);
        $this->athlete = Athlete::factory()->create([
            'competition_id' => $this->competition->id, 'sexe' => 'F', 'prenom' => 'Léa', 'nom' => 'Garcia',
            'date_naissance' => '1995-04-15', 'statut' => 'termine',
            'weight_category_id' => $this->competition->weightCategories()->create(['sexe' => 'F', 'nom' => '-63 kg', 'ordre' => 0])->id,
            'age_category_id' => $this->competition->ageCategories()->create(['nom' => 'Senior', 'ordre' => 0])->id,
        ]);
        $this->athlete->passages()->create(['repetitions' => 12, 'statut' => 'termine']);
    }

    /** The site answers; its list of competitions online is $online. */
    private function fakeSite(array $online = []): void
    {
        Http::fake(function (Request $request) use ($online) {
            return $request->method() === 'GET'
                ? Http::response(['competitions' => array_map(fn ($code) => ['code' => $code], $online)])
                : Http::response(['ok' => true]);
        });
    }

    private function posts(): array
    {
        return Http::recorded(fn (Request $request) => $request->method() === 'POST')->all();
    }

    public function test_the_ranking_is_sent_to_the_competitions_page_with_the_key_and_without_personal_details(): void
    {
        $this->fakeSite();

        $this->assertSame('publie', app(OnlineRankingPublisher::class)->tick());

        Http::assertSent(function (Request $request) {
            $body = $request->body();

            return $request->method() === 'POST'
                && $request->url() === self::URL.'?code='.$this->competition->code_public
                && $request->hasHeader('Authorization', 'Bearer cle-de-test')
                && $request['competition']['nom'] === 'Challenge 100 kg'
                && $request['groups'][0]['athletes'][0]['nom_complet'] === 'Léa Garcia'
                && $request['groups'][0]['athletes'][0]['repetitions'] === 12
                && filled($request['publie_le'])
                && ! str_contains($body, '1995') && ! str_contains($body, 'poids');
        });
    }

    public function test_only_the_published_competitions_each_on_its_own_page(): void
    {
        $this->fakeSite();
        $other = Competition::factory()->create(['statut' => 'en_cours', 'nom' => 'Open de printemps', 'en_ligne' => true]);
        $hidden = Competition::factory()->create(['statut' => 'en_cours', 'nom' => 'Pas en ligne']);

        app(OnlineRankingPublisher::class)->tick();

        $urls = collect($this->posts())->map(fn ($pair) => $pair[0]->url())->sort()->values()->all();
        $this->assertEquals(collect([$this->competition, $other])->map(fn ($c) => self::URL.'?code='.$c->code_public)->sort()->values()->all(), $urls);
        $this->assertStringNotContainsString($hidden->code_public, implode(' ', $urls));
    }

    public function test_pages_no_longer_published_are_removed_from_the_site(): void
    {
        // A page left online by an earlier run, and this competition.
        $this->fakeSite(['oldold', $this->competition->code_public]);
        $publisher = app(OnlineRankingPublisher::class);

        $publisher->tick();
        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && $request->url() === self::URL.'?code=oldold');

        // Unticked: its page goes at the next tick.
        $this->competition->update(['en_ligne' => false]);
        $this->assertSame('aucune', $publisher->tick());
        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && $request->url() === self::URL.'?code='.$this->competition->code_public);
    }

    public function test_it_sends_every_passage_group_with_the_athletes_still_to_come(): void
    {
        $this->fakeSite();
        $group = $this->competition->passageGroups()->create(['nom' => 'Groupe 1', 'ordre' => 1]);
        $this->athlete->update(['passage_group_id' => $group->id]);
        Athlete::factory()->create([
            'competition_id' => $this->competition->id, 'sexe' => 'M', 'prenom' => 'Tom', 'nom' => 'Arnal',
            'passage_group_id' => $group->id, 'statut' => 'a_venir',
        ]);

        app(OnlineRankingPublisher::class)->tick();

        Http::assertSent(function (Request $request) {
            if ($request->method() !== 'POST') {
                return false;
            }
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
        $this->fakeSite();
        $publisher = app(OnlineRankingPublisher::class);

        $this->assertSame('publie', $publisher->tick());
        $this->assertSame('inchange', $publisher->tick());

        $this->athlete->passages()->first()->update(['repetitions' => 13]);
        $this->assertSame('publie', $publisher->tick());

        $this->travel(OnlineRankingPublisher::HEARTBEAT_SECONDS + 1)->seconds();
        $this->assertSame('maintenu', $publisher->tick());

        $this->assertCount(3, $this->posts());
    }

    public function test_without_internet_it_fails_quietly_and_retries(): void
    {
        Http::fakeSequence(self::URL.'*')
            ->pushFailedConnection()
            ->push(['competitions' => []])
            ->push(['ok' => true]);
        $publisher = app(OnlineRankingPublisher::class);

        $this->assertStringStartsWith('echec', $publisher->tick());
        $this->assertSame('publie', $publisher->tick());
    }

    public function test_a_refused_key_is_a_failure(): void
    {
        Http::fake([self::URL.'*' => Http::response(['message' => 'Clé refusée'], 401)]);

        $this->assertStringStartsWith('echec', app(OnlineRankingPublisher::class)->tick());
    }

    public function test_the_command_refuses_to_run_without_configuration(): void
    {
        config(['services.classement_en_ligne' => ['url' => null, 'token' => null]]);

        $this->artisan('fo:publier-classement')->assertFailed();
    }

    public function test_the_command_publishes_once_and_can_empty_the_site(): void
    {
        $this->fakeSite();

        $this->artisan('fo:publier-classement')->expectsOutputToContain('publie')->assertSuccessful();
        $this->artisan('fo:publier-classement', ['--vider' => true])->expectsOutputToContain('vidé')->assertSuccessful();

        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && $request->url() === self::URL);
    }

    public function test_the_organiser_publishes_and_removes_a_competition_from_the_dashboard(): void
    {
        $this->fakeSite();
        $admin = User::factory()->create();
        $competition = Competition::factory()->create(['user_id' => $admin->id, 'statut' => 'en_cours']);
        $this->actingAs($admin)->post("/admin/competitions/{$competition->id}/entrer");

        $this->actingAs($admin)->get('/admin')->assertSee('Publier en ligne');
        $this->actingAs($admin)->post("/admin/competitions/{$competition->id}/en-ligne")->assertSessionHas('success');
        $this->assertTrue($competition->fresh()->en_ligne);
        $this->actingAs($admin)->get('/admin')
            ->assertSee('Retirer du site en ligne')
            ->assertSee("https://classement.example.test/c/{$competition->code_public}");

        $this->actingAs($admin)->post("/admin/competitions/{$competition->id}/en-ligne")->assertSessionHas('success');
        $this->assertFalse($competition->fresh()->en_ligne);
        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '?code='.$competition->code_public));

        // Another organiser's competition: not theirs.
        $this->actingAs(User::factory()->create())->post("/admin/competitions/{$competition->id}/en-ligne")->assertNotFound();
    }

    public function test_purging_the_personal_data_removes_the_competitions_page(): void
    {
        $this->fakeSite();
        $this->competition->update(['statut' => 'terminee']);

        $this->artisan('fo:purger-donnees', ['competition' => $this->competition->id])
            ->expectsConfirmation("« {$this->competition->nom} » : anonymiser 1 athlète(s) (noms, clubs, jour et mois de naissance ; résultats conservés) ? C'est irréversible.", 'yes')
            ->expectsOutputToContain('Page de classement en ligne retirée')
            ->assertSuccessful();

        $this->assertFalse($this->competition->fresh()->en_ligne);
        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && $request->url() === self::URL.'?code='.$this->competition->code_public);
    }
}
