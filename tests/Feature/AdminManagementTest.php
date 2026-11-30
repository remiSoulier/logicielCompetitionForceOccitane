<?php

namespace Tests\Feature;

use App\Models\Athlete;
use App\Models\Competition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_can_create_a_competition(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/admin/competitions', [
            'nom' => 'Challenge Développé Couché',
            'date' => '2026-11-14',
            'lieu' => 'Toulouse',
        ])->assertRedirect(route('admin.dashboard'));

        // The creator owns it and is inside it.
        $this->assertDatabaseHas('competitions', ['nom' => 'Challenge Développé Couché', 'user_id' => $user->id]);
        $this->assertSame(Competition::first()->id, session('current_competition_id'));
    }

    private function makeCompetitionWithCategories(): Competition
    {
        $competition = Competition::factory()->create(['date' => '2026-09-26']);
        $competition->weightCategories()->create(['sexe' => 'M', 'nom' => '-70 kg', 'poids_min' => null, 'poids_max' => 70, 'ordre' => 0]);
        $competition->weightCategories()->create(['sexe' => 'M', 'nom' => '+100 kg', 'poids_min' => 100, 'poids_max' => null, 'ordre' => 1]);
        $competition->ageCategories()->create(['nom' => 'Junior', 'age_min' => 18, 'age_max' => 23, 'ordre' => 0]);
        session(['current_competition_id' => $competition->id]);

        return $competition;
    }

    private function athletePayload(array $overrides = []): array
    {
        return array_merge([
            'prenom' => 'Thomas',
            'nom' => 'Martin',
            'sexe' => 'M',
            'date_naissance' => '2006-03-10',
            'poids' => 104.2,
            'club' => 'Toulouse Force Club',
        ], $overrides);
    }

    public function test_creating_an_athlete_stores_the_chosen_bar_and_detects_categories(): void
    {
        $user = User::factory()->create();
        $competition = $this->makeCompetitionWithCategories();
        // A bar lighter than the "usual" one for the category: the choice is free.
        $bar = $competition->bars()->create(['sexe' => 'M', 'charge' => 60]);

        $this->actingAs($user)->post('/admin/athletes', $this->athletePayload(['bar_id' => $bar->id]))
            ->assertRedirect(route('admin.athletes.index'));

        $athlete = Athlete::where('nom', 'Martin')->firstOrFail();
        $this->assertSame($bar->id, $athlete->bar_id);
        $this->assertSame('+100 kg', $athlete->weightCategory->nom);
        $this->assertSame('Junior', $athlete->ageCategory->nom);
    }

    public function test_the_admin_can_override_a_detected_category(): void
    {
        $user = User::factory()->create();
        $competition = $this->makeCompetitionWithCategories();
        $bar = $competition->bars()->create(['sexe' => 'M', 'charge' => 100]);
        $light = $competition->weightCategories()->where('nom', '-70 kg')->first();

        $this->actingAs($user)->post('/admin/athletes', $this->athletePayload([
            'bar_id' => $bar->id,
            'weight_category_id' => $light->id,
        ]))->assertRedirect(route('admin.athletes.index'));

        $athlete = Athlete::where('nom', 'Martin')->firstOrFail();
        $this->assertSame($light->id, $athlete->weight_category_id);
        $this->assertSame('Junior', $athlete->ageCategory->nom);
    }

    public function test_an_athlete_must_choose_a_bar_of_their_sex(): void
    {
        $user = User::factory()->create();
        $competition = $this->makeCompetitionWithCategories();
        $womenBar = $competition->bars()->create(['sexe' => 'F', 'charge' => 50]);

        $this->actingAs($user)->post('/admin/athletes', $this->athletePayload())
            ->assertSessionHasErrors('bar_id');
        $this->actingAs($user)->post('/admin/athletes', $this->athletePayload(['bar_id' => $womenBar->id]))
            ->assertSessionHasErrors('bar_id');

        $this->assertDatabaseMissing('athletes', ['nom' => 'Martin']);
    }

    public function test_the_admin_can_change_an_athletes_bar(): void
    {
        $user = User::factory()->create();
        $competition = $this->makeCompetitionWithCategories();
        $bar60 = $competition->bars()->create(['sexe' => 'M', 'charge' => 60]);
        $bar100 = $competition->bars()->create(['sexe' => 'M', 'charge' => 100]);
        $athlete = Athlete::factory()->create(['competition_id' => $competition->id, 'sexe' => 'M', 'bar_id' => $bar60->id]);

        $this->actingAs($user)->put("/admin/athletes/{$athlete->id}", $this->athletePayload(['bar_id' => $bar100->id]))
            ->assertRedirect(route('admin.athletes.index'));

        $this->assertSame($bar100->id, $athlete->fresh()->bar_id);
    }

    public function test_bars_are_unique_per_sex(): void
    {
        $user = User::factory()->create();
        $competition = $this->makeCompetitionWithCategories();

        $this->actingAs($user)->post('/admin/categories/bars', ['sexe' => 'M', 'charge' => 100])->assertSessionHasNoErrors();
        $this->actingAs($user)->post('/admin/categories/bars', ['sexe' => 'F', 'charge' => 100])->assertSessionHasNoErrors();
        $this->actingAs($user)->post('/admin/categories/bars', ['sexe' => 'M', 'charge' => 100])->assertSessionHasErrors('charge');

        $this->assertSame(2, $competition->bars()->count());
    }

    public function test_deleting_a_chosen_bar_transfers_its_athletes(): void
    {
        $user = User::factory()->create();
        $competition = $this->makeCompetitionWithCategories();
        $bar80 = $competition->bars()->create(['sexe' => 'M', 'charge' => 80]);
        $bar100 = $competition->bars()->create(['sexe' => 'M', 'charge' => 100]);
        $athlete = Athlete::factory()->create(['competition_id' => $competition->id, 'sexe' => 'M', 'bar_id' => $bar80->id]);

        $this->actingAs($user)->delete("/admin/categories/bars/{$bar80->id}", ['transfer_to' => $bar100->id])
            ->assertSessionHas('success');

        $this->assertModelMissing($bar80);
        $this->assertSame($bar100->id, $athlete->fresh()->bar_id);
    }

    public function test_deleting_a_chosen_bar_without_transfer_leaves_athletes_to_choose_again(): void
    {
        $user = User::factory()->create();
        $competition = $this->makeCompetitionWithCategories();
        $bar = $competition->bars()->create(['sexe' => 'M', 'charge' => 80]);
        $athlete = Athlete::factory()->create(['competition_id' => $competition->id, 'sexe' => 'M', 'bar_id' => $bar->id]);

        $this->actingAs($user)->delete("/admin/categories/bars/{$bar->id}")->assertSessionHas('success');

        $this->assertModelMissing($bar);
        $this->assertNull($athlete->fresh()->bar_id);
    }

    public function test_a_bar_cannot_be_transferred_to_a_bar_of_the_other_sex(): void
    {
        $user = User::factory()->create();
        $competition = $this->makeCompetitionWithCategories();
        $menBar = $competition->bars()->create(['sexe' => 'M', 'charge' => 80]);
        $womenBar = $competition->bars()->create(['sexe' => 'F', 'charge' => 50]);
        Athlete::factory()->create(['competition_id' => $competition->id, 'sexe' => 'M', 'bar_id' => $menBar->id]);

        $this->actingAs($user)->delete("/admin/categories/bars/{$menBar->id}", ['transfer_to' => $womenBar->id])
            ->assertSessionHasErrors('transfer_to');

        $this->assertModelExists($menBar);
    }

    public function test_a_bar_already_used_in_a_passage_cannot_be_deleted(): void
    {
        $user = User::factory()->create();
        $competition = $this->makeCompetitionWithCategories();
        $bar = $competition->bars()->create(['sexe' => 'M', 'charge' => 80]);
        $other = $competition->bars()->create(['sexe' => 'M', 'charge' => 100]);
        $finished = Athlete::factory()->create(['competition_id' => $competition->id, 'sexe' => 'M', 'bar_id' => $bar->id, 'statut' => 'termine']);

        $this->actingAs($user)->delete("/admin/categories/bars/{$bar->id}", ['transfer_to' => $other->id])
            ->assertSessionHas('error');

        $this->assertModelExists($bar);
        $this->assertSame($bar->id, $finished->fresh()->bar_id);
    }

    public function test_a_forfait_athlete_is_excluded_from_the_ordre_de_passage_screen(): void
    {
        $user = User::factory()->create();
        $competition = Competition::factory()->create();
        session(['current_competition_id' => $competition->id]);

        $active = Athlete::factory()->create(['competition_id' => $competition->id, 'statut' => 'a_venir', 'nom' => 'EnLice']);
        Athlete::factory()->create(['competition_id' => $competition->id, 'statut' => 'forfait', 'nom' => 'Forfait']);

        $response = $this->actingAs($user)->get('/admin/ordre-passage');

        $response->assertOk();
        $response->assertSee('EnLice');
        $response->assertDontSee('Forfait');
    }

    public function test_declaring_an_athlete_forfait_updates_their_status(): void
    {
        $user = User::factory()->create();
        $athlete = Athlete::factory()->create(['statut' => 'a_venir']);
        session(['current_competition_id' => $athlete->competition_id]);

        $this->actingAs($user)->post("/admin/athletes/{$athlete->id}/forfait")->assertRedirect();

        $this->assertSame('forfait', $athlete->fresh()->statut);
    }

    public function test_only_an_upcoming_athlete_can_be_declared_forfait(): void
    {
        $user = User::factory()->create();

        foreach (['en_cours', 'termine'] as $statut) {
            $athlete = Athlete::factory()->create(['statut' => $statut]);

            $this->actingAs($user)->post("/admin/athletes/{$athlete->id}/forfait")->assertSessionHas('error');

            $this->assertSame($statut, $athlete->fresh()->statut);
        }
    }

    public function test_restoring_a_finished_athlete_is_refused(): void
    {
        $user = User::factory()->create();
        $athlete = Athlete::factory()->create(['statut' => 'termine']);

        $this->actingAs($user)->post("/admin/athletes/{$athlete->id}/restore")->assertSessionHas('error');

        $this->assertSame('termine', $athlete->fresh()->statut);
    }

    public function test_the_athlete_list_can_be_filtered_by_sex(): void
    {
        $user = User::factory()->create();
        $competition = $this->makeCompetitionWithCategories();
        Athlete::factory()->create(['competition_id' => $competition->id, 'sexe' => 'F', 'nom' => 'Qzfemmetest']);
        Athlete::factory()->create(['competition_id' => $competition->id, 'sexe' => 'M', 'nom' => 'Qzhommetest']);

        $this->actingAs($user)->get('/admin/athletes?sexe=F')
            ->assertOk()
            ->assertSee('Qzfemmetest')
            ->assertDontSee('Qzhommetest');
    }

    public function test_the_athlete_list_colours_age_categories_and_sexes(): void
    {
        $user = User::factory()->create();
        $competition = $this->makeCompetitionWithCategories();
        $competition->ageCategories()->create(['nom' => 'Master', 'age_min' => 40, 'ordre' => 2]);
        $junior = $competition->ageCategories()->where('nom', 'Junior')->first();
        $master = $competition->ageCategories()->where('nom', 'Master')->first();
        Athlete::factory()->create(['competition_id' => $competition->id, 'sexe' => 'F', 'age_category_id' => $junior->id]);

        $this->assertNotSame($junior->badgeClasses(), $master->badgeClasses());

        $this->actingAs($user)->get('/admin/athletes')
            ->assertOk()
            ->assertSee('Légende')
            ->assertSee($junior->badgeClasses())
            ->assertSee('bg-pink-500');
    }

    public function test_the_athlete_list_can_be_sorted_by_every_column(): void
    {
        $user = User::factory()->create();
        $competition = $this->makeCompetitionWithCategories();
        $junior = $competition->ageCategories()->where('nom', 'Junior')->first();
        $master = $competition->ageCategories()->create(['nom' => 'Master', 'age_min' => 40, 'ordre' => 2]);
        $light = $competition->bars()->create(['sexe' => 'M', 'charge' => 60]);
        $heavy = $competition->bars()->create(['sexe' => 'M', 'charge' => 150]);

        Athlete::factory()->create(['competition_id' => $competition->id, 'sexe' => 'M', 'nom' => 'Zzmaster', 'age_category_id' => $master->id, 'bar_id' => $light->id]);
        Athlete::factory()->create(['competition_id' => $competition->id, 'sexe' => 'M', 'nom' => 'Aajunior', 'age_category_id' => $junior->id, 'bar_id' => $heavy->id]);
        Athlete::factory()->create(['competition_id' => $competition->id, 'sexe' => 'M', 'nom' => 'Mmsanscat', 'age_category_id' => null, 'bar_id' => $light->id]);

        $this->actingAs($user)->get('/admin/athletes?sort=nom&dir=asc')->assertSeeInOrder(['Aajunior', 'Mmsanscat', 'Zzmaster']);
        $this->actingAs($user)->get('/admin/athletes?sort=nom&dir=desc')->assertSeeInOrder(['Zzmaster', 'Mmsanscat', 'Aajunior']);
        // Missing category always last, whatever the direction.
        $this->actingAs($user)->get('/admin/athletes?sort=age&dir=asc')->assertSeeInOrder(['Aajunior', 'Zzmaster', 'Mmsanscat']);
        $this->actingAs($user)->get('/admin/athletes?sort=age&dir=desc')->assertSeeInOrder(['Zzmaster', 'Aajunior', 'Mmsanscat']);
        $this->actingAs($user)->get('/admin/athletes?sort=barre&dir=desc')->assertSeeInOrder(['Aajunior', 'Zzmaster']);

        foreach (['position', 'sexe', 'poids', 'groupe', 'statut', 'reps', 'inconnu'] as $column) {
            $this->actingAs($user)->get("/admin/athletes?sort={$column}")->assertOk();
        }
    }

    public function test_the_charge_of_a_bar_already_used_in_competition_is_locked(): void
    {
        $user = User::factory()->create();
        $competition = $this->makeCompetitionWithCategories();
        $used = $competition->bars()->create(['sexe' => 'M', 'charge' => 80]);
        $chosen = $competition->bars()->create(['sexe' => 'M', 'charge' => 100]);
        Athlete::factory()->create(['competition_id' => $competition->id, 'sexe' => 'M', 'bar_id' => $used->id, 'statut' => 'termine']);
        Athlete::factory()->create(['competition_id' => $competition->id, 'sexe' => 'M', 'bar_id' => $chosen->id, 'statut' => 'a_venir']);

        // A finished result was achieved with 80 kg: the charge cannot move.
        $this->actingAs($user)->put("/admin/categories/bars/{$used->id}", ['sexe' => 'M', 'charge' => 85])->assertSessionHas('error');
        $this->assertSame('80.00', $used->fresh()->charge);

        // Saving the same charge again is harmless.
        $this->actingAs($user)->put("/admin/categories/bars/{$used->id}", ['sexe' => 'M', 'charge' => 80])->assertSessionHas('success');

        // Only registered, nobody has competed yet: still editable.
        $this->actingAs($user)->put("/admin/categories/bars/{$chosen->id}", ['sexe' => 'M', 'charge' => 110])->assertSessionHas('success');
        $this->assertSame('110.00', $chosen->fresh()->charge);

        $this->actingAs($user)->get('/admin/categories')->assertOk()->assertSee('Verrouillée');
    }

    public function test_validation_errors_are_in_french(): void
    {
        $user = User::factory()->create();
        $this->makeCompetitionWithCategories();

        $this->actingAs($user)->post('/admin/athletes', ['poids' => 'lourd'])
            ->assertSessionHasErrors([
                'nom' => 'Le champ nom est obligatoire.',
                'poids' => 'Le champ poids de corps doit être un nombre.',
                'bar_id' => 'Choisissez la barre de l\'athlète.',
            ]);
    }

    public function test_a_category_chosen_by_hand_is_flagged_as_manual(): void
    {
        $user = User::factory()->create();
        $competition = $this->makeCompetitionWithCategories();
        $bar = $competition->bars()->create(['sexe' => 'M', 'charge' => 100]);
        $light = $competition->weightCategories()->where('nom', '-70 kg')->first();
        $heavy = $competition->weightCategories()->where('nom', '+100 kg')->first();

        // Detected category chosen explicitly: still automatic.
        $this->actingAs($user)->post('/admin/athletes', $this->athletePayload(['bar_id' => $bar->id, 'weight_category_id' => $heavy->id]));
        $this->assertFalse(Athlete::where('nom', 'Martin')->first()->weight_category_manual);

        // A different category: a manual correction.
        $this->actingAs($user)->post('/admin/athletes', $this->athletePayload(['nom' => 'Durand', 'bar_id' => $bar->id, 'weight_category_id' => $light->id]));
        $this->assertTrue(Athlete::where('nom', 'Durand')->first()->weight_category_manual);
    }

    public function test_categories_are_recalculated_after_a_change_of_bounds_except_manual_ones(): void
    {
        $user = User::factory()->create();
        $competition = $this->makeCompetitionWithCategories();
        $bar = $competition->bars()->create(['sexe' => 'M', 'charge' => 100]);
        $light = $competition->weightCategories()->where('nom', '-70 kg')->first();

        // 75 kg: no weight category matches (-70 kg / +100 kg).
        $this->actingAs($user)->post('/admin/athletes', $this->athletePayload(['nom' => 'Auto', 'poids' => 75, 'bar_id' => $bar->id]));
        // Same weight, placed by hand in -70 kg.
        $this->actingAs($user)->post('/admin/athletes', $this->athletePayload(['nom' => 'Manuel', 'poids' => 75, 'bar_id' => $bar->id, 'weight_category_id' => $light->id]));
        $auto = Athlete::where('nom', 'Auto')->first();
        $manual = Athlete::where('nom', 'Manuel')->first();
        $this->assertNull($auto->weight_category_id);
        $this->assertTrue($manual->weight_category_manual);

        // The bound moves to 80 kg: 75 kg now belongs to this category.
        $this->actingAs($user)->put("/admin/categories/weight/{$light->id}", ['sexe' => 'M', 'nom' => '-80 kg', 'poids_max' => 80]);

        $this->actingAs($user)->get('/admin/categories')->assertOk()->assertSee('1 athlète(s) ne sont plus dans la catégorie');
        $this->actingAs($user)->post('/admin/categories/recalculer')->assertSessionHas('success');
        $this->assertSame($light->id, $auto->fresh()->weight_category_id);

        // Back to 70 kg: the automatic one leaves the category, the manual one stays.
        $this->actingAs($user)->put("/admin/categories/weight/{$light->id}", ['sexe' => 'M', 'nom' => '-70 kg', 'poids_max' => 70]);
        $this->actingAs($user)->post('/admin/categories/recalculer');
        $this->assertNull($auto->fresh()->weight_category_id);
        $this->assertSame($light->id, $manual->fresh()->weight_category_id);

        $this->actingAs($user)->post('/admin/categories/recalculer')
            ->assertSessionHas('success', 'Toutes les catégories automatiques étaient déjà à jour.');
    }

    public function test_the_lightest_category_without_minimum_can_be_edited(): void
    {
        $user = User::factory()->create();
        $competition = $this->makeCompetitionWithCategories();
        $light = $competition->weightCategories()->where('nom', '-70 kg')->first();

        // Empty minimum, as sent by the form for the first category.
        $this->actingAs($user)->put("/admin/categories/weight/{$light->id}", ['sexe' => 'M', 'nom' => '-72 kg', 'poids_min' => '', 'poids_max' => 72])
            ->assertSessionHasNoErrors();
        $this->assertSame('72.00', $light->fresh()->poids_max);

        // A minimum above the maximum is still refused.
        $this->actingAs($user)->put("/admin/categories/weight/{$light->id}", ['sexe' => 'M', 'nom' => '-72 kg', 'poids_min' => 90, 'poids_max' => 72])
            ->assertSessionHasErrors('poids_max');

        $this->actingAs($user)->post('/admin/categories/age', ['nom' => 'Cadet', 'age_min' => '', 'age_max' => 17])->assertSessionHasNoErrors();
    }
}
