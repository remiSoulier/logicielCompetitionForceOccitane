<?php

namespace Tests\Browser;

use App\Models\Athlete;
use App\Models\Competition;
use App\Models\User;
use App\Services\AccessCodeService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The three screens that rely on JavaScript, clicked in a real Chrome.
 */
class ParcoursCompetitionTest extends DuskTestCase
{
    use DatabaseMigrations;

    private Competition $competition;

    private array $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->competition = Competition::factory()->create(['statut' => 'en_cours', 'nom' => 'Challenge Dusk']);
        $this->category = [
            'bar_id' => $this->competition->bars()->create(['sexe' => 'F', 'charge' => 50])->id,
            'weight_category_id' => $this->competition->weightCategories()->create(['sexe' => 'F', 'nom' => '-63 kg', 'poids_min' => 57.01, 'poids_max' => 63, 'ordre' => 0])->id,
            'age_category_id' => $this->competition->ageCategories()->create(['nom' => 'Senior', 'age_min' => 24, 'age_max' => 39, 'ordre' => 0])->id,
        ];
    }

    private function athlete(array $attributes = []): Athlete
    {
        return Athlete::factory()->create(array_merge(
            ['competition_id' => $this->competition->id, 'sexe' => 'F', 'statut' => 'a_venir'],
            $this->category,
            $attributes,
        ));
    }

    public function test_the_regie_counts_with_the_buttons_and_the_keyboard(): void
    {
        $athlete = $this->athlete(['prenom' => 'Léa', 'nom' => 'Garcia']);

        $code = app(AccessCodeService::class)->generate($this->competition, 'regie', null, null);
        $this->browse(function (Browser $browser) use ($code) {
            $browser->visit('/acces/'.$code->code)
                ->click('form button[type=submit]')
                ->waitUntil('document.querySelector("#regie-idle-name").textContent.includes("Léa")')
                ->click('#regie-start-btn')
                ->waitFor('#regie-plus')
                ->click('#regie-plus')
                ->waitForTextIn('#regie-counter', '1')
                ->click('#regie-plus')
                ->waitForTextIn('#regie-counter', '2')
                ->click('#regie-plus')
                ->waitForTextIn('#regie-counter', '3')
                ->click('#regie-minus')
                ->waitForTextIn('#regie-counter', '2')
                // Space bar = +1, the operator's shortcut (« + » depends on the keyboard layout).
                ->keys('#regie-plus', '{space}')
                ->waitForTextIn('#regie-counter', '3')
                ->pause(500)
                ->assertSeeIn('#regie-counter', '3');
        });

        $this->assertSame(3, $athlete->fresh()->passages()->first()->repetitions);
    }

    public function test_moving_a_group_is_saved_without_reloading_the_page(): void
    {
        $first = $this->competition->passageGroups()->create(['nom' => 'Groupe Alpha', 'ordre' => 1]);
        $second = $this->competition->passageGroups()->create(['nom' => 'Groupe Bravo', 'ordre' => 2]);
        $first->categories()->create($this->category);
        $this->athlete(['passage_group_id' => $second->id]);

        $this->browse(function (Browser $browser) {
            // The admin enters the competition from the list (« → »).
            $browser->loginAs(User::factory()->create())
                ->visit('/admin/competitions')
                ->screenshot('liste-competitions')
                ->click('button[aria-label="Entrer dans Challenge Dusk"]')
                ->waitFor('form[action$="competitions/sortir"]')
                ->visit('/admin/ordre-passage')
                ->waitFor('section[data-group-section]')
                ->script('window.__sansRechargement = true;');

            $browser->click('section[data-group-section] form[data-direction="down"] button')
                ->waitForTextIn('#order-status', 'Ordre enregistré');

            $state = $browser->script(
                'return [window.__sansRechargement === true, document.querySelector("section[data-group-section] input[name=nom]").value];'
            )[0];
            $this->assertSame([true, 'Groupe Bravo'], $state);

            // And it was really saved.
            $browser->refresh()->waitFor('section[data-group-section]')
                ->assertInputValue('section[data-group-section] input[name=nom]', 'Groupe Bravo');
        });

        $this->assertSame(['Groupe Bravo', 'Groupe Alpha'], $this->competition->passageGroups()->orderBy('ordre')->pluck('nom')->all());
    }

    public function test_the_athlete_form_only_offers_the_bars_of_the_chosen_sex(): void
    {
        $this->competition->bars()->create(['sexe' => 'M', 'charge' => 150]);
        $this->competition->update(['date' => '2026-11-30']);

        // True when the bar buttons offered are exactly the given charges.
        $offered = fn (string $charges) => sprintf(
            '[...document.querySelectorAll("input[name=bar_id]")].map(i => i.nextElementSibling.textContent.replace(" kg", "")).join(",") === "%s"',
            $charges,
        );

        $this->browse(function (Browser $browser) use ($offered) {
            // The admin enters the competition from the list (« → »).
            $browser->loginAs(User::factory()->create())
                ->visit('/admin/competitions')
                ->click('button[aria-label="Entrer dans Challenge Dusk"]')
                ->waitFor('form[action$="competitions/sortir"]')
                ->visit('/admin/athletes/create')
                ->waitFor('select[name=sexe]')
                ->select('sexe', 'F')
                ->waitUntil($offered('50'))
                ->select('sexe', 'M')
                ->waitUntil($offered('150'))
                ->select('sexe', 'F')
                ->waitUntil($offered('50'))
                ->type('prenom', 'Inès')
                ->type('nom', 'Navigateur')
                // A date field's typing format depends on Chrome's locale.
                ->script('const d = document.querySelector("input[name=date_naissance]"); d.value = "1995-04-15"; d.dispatchEvent(new Event("input")); d.dispatchEvent(new Event("change"));');

            $browser->type('poids', '61.5')
                ->click('label:has(input[name=bar_id])')
                ->click('form[action$="/athletes"] button:not([type=button])')
                ->waitForText('Athlète créé.');
        });

        $athlete = Athlete::where('nom', 'Navigateur')->firstOrFail();
        $this->assertSame($this->category['bar_id'], $athlete->bar_id);
        $this->assertSame($this->category['weight_category_id'], $athlete->weight_category_id);
    }
}
