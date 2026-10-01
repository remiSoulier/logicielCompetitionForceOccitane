<?php

namespace Tests\Feature;

use App\Models\Athlete;
use App\Models\Competition;
use App\Models\PassageGroupCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PassageGroupManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Competition $competition;

    private array $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->competition = Competition::factory()->create();
        session(['current_competition_id' => $this->competition->id]);

        $this->category = [
            'bar_id' => $this->competition->bars()->create(['sexe' => 'F', 'charge' => 50])->id,
            'weight_category_id' => $this->competition->weightCategories()->create(['sexe' => 'F', 'nom' => '-63 kg', 'ordre' => 0])->id,
            'age_category_id' => $this->competition->ageCategories()->create(['nom' => 'Senior', 'ordre' => 0])->id,
        ];
    }

    private function athlete(array $attributes = []): Athlete
    {
        return Athlete::factory()->create(array_merge(
            ['competition_id' => $this->competition->id, 'sexe' => 'F'],
            $this->category,
            $attributes,
        ));
    }

    private function assignCategory(?int $groupId, ?array $category = null)
    {
        return $this->actingAs($this->user)->post('/admin/ordre-passage/categories/affecter', [
            'assignments' => [($category ?? $this->category) + ['passage_group_id' => $groupId]],
        ]);
    }

    public function test_the_admin_creates_groups_in_order(): void
    {
        $this->actingAs($this->user)->post('/admin/ordre-passage/groupes', ['nom' => 'Groupe 1'])->assertSessionHas('success');
        $this->actingAs($this->user)->post('/admin/ordre-passage/groupes', ['nom' => 'Prime time'])->assertSessionHas('success');

        $this->assertSame(['Groupe 1', 'Prime time'], $this->competition->passageGroups()->orderBy('ordre')->pluck('nom')->all());
    }

    public function test_a_category_moves_from_one_group_to_another(): void
    {
        $first = $this->competition->passageGroups()->create(['nom' => 'Groupe 1', 'ordre' => 1]);
        $second = $this->competition->passageGroups()->create(['nom' => 'Groupe 2', 'ordre' => 2]);

        $this->assignCategory($first->id)->assertSessionHas('success');
        $this->assignCategory($second->id)->assertSessionHas('success');

        $this->assertSame(1, PassageGroupCategory::count());
        $this->assertSame($second->id, PassageGroupCategory::first()->passage_group_id);
    }

    public function test_an_athlete_can_be_assigned_individually_and_back_to_their_category(): void
    {
        $regular = $this->competition->passageGroups()->create(['nom' => 'Groupe 1', 'ordre' => 1]);
        $primeTime = $this->competition->passageGroups()->create(['nom' => 'Prime time', 'ordre' => 2]);
        $regular->categories()->create($this->category);
        $athlete = $this->athlete();

        $this->actingAs($this->user)->post("/admin/ordre-passage/{$athlete->id}/groupe", ['passage_group_id' => $primeTime->id]);
        $this->assertSame($primeTime->id, $athlete->fresh()->passage_group_id);

        // Choosing the category's own group is not an individual assignment.
        $this->actingAs($this->user)->post("/admin/ordre-passage/{$athlete->id}/groupe", ['passage_group_id' => $regular->id]);
        $this->assertNull($athlete->fresh()->passage_group_id);
    }

    public function test_reassigning_a_category_keeps_individually_assigned_athletes(): void
    {
        $first = $this->competition->passageGroups()->create(['nom' => 'Groupe 1', 'ordre' => 1]);
        $second = $this->competition->passageGroups()->create(['nom' => 'Groupe 2', 'ordre' => 2]);
        $primeTime = $this->competition->passageGroups()->create(['nom' => 'Prime time', 'ordre' => 3]);
        $first->categories()->create($this->category);
        $star = $this->athlete(['passage_group_id' => $primeTime->id]);

        $this->assignCategory($second->id);

        $this->assertSame($primeTime->id, $star->fresh()->passage_group_id);
    }

    public function test_deleting_a_group_releases_its_athletes(): void
    {
        $group = $this->competition->passageGroups()->create(['nom' => 'Groupe 1', 'ordre' => 1]);
        $group->categories()->create($this->category);
        $athlete = $this->athlete(['passage_group_id' => $group->id]);

        $this->actingAs($this->user)->delete("/admin/ordre-passage/groupes/{$group->id}")->assertSessionHas('success');

        $this->assertSame(0, PassageGroupCategory::count());
        $this->assertNull($athlete->fresh()->passage_group_id);
    }

    public function test_groups_of_another_competition_cannot_be_edited(): void
    {
        $other = Competition::factory()->create();
        $foreign = $other->passageGroups()->create(['nom' => 'Ailleurs', 'ordre' => 1]);

        $this->actingAs($this->user)->delete("/admin/ordre-passage/groupes/{$foreign->id}")->assertNotFound();
        $this->assertModelExists($foreign);
    }

    public function test_the_passage_order_screen_lists_groups(): void
    {
        $group = $this->competition->passageGroups()->create(['nom' => 'Prime time', 'ordre' => 1]);
        $this->athlete(['nom' => 'Garcia', 'passage_group_id' => $group->id]);

        $this->actingAs($this->user)->get('/admin/ordre-passage')
            ->assertOk()
            ->assertSee('Prime time')
            ->assertSee('Garcia')
            ->assertSee('Individuel');
    }

    public function test_categories_without_a_group_are_listed_and_sortable(): void
    {
        $this->competition->passageGroups()->create(['nom' => 'Groupe 1', 'ordre' => 1]);
        $heavyBar = $this->competition->bars()->create(['sexe' => 'F', 'charge' => 70]);
        $this->athlete();
        $this->athlete();
        $this->athlete(['bar_id' => $heavyBar->id]);

        $this->actingAs($this->user)->get('/admin/ordre-passage')
            ->assertOk()
            ->assertSee('2 catégorie(s) sans groupe')
            ->assertSeeInOrder(['50 kg', '70 kg']);

        $this->actingAs($this->user)->get('/admin/ordre-passage?cat_sort=barre&cat_dir=desc')
            ->assertSeeInOrder(['70 kg', '50 kg']);

        // Most populated category first by default when sorting by athletes.
        $this->actingAs($this->user)->get('/admin/ordre-passage?cat_sort=athletes')
            ->assertSeeInOrder(['50 kg', '70 kg']);

        foreach (['age', 'sexe', 'poids', 'inconnu'] as $column) {
            $this->actingAs($this->user)->get("/admin/ordre-passage?cat_sort={$column}")->assertOk();
        }
    }

    public function test_several_categories_are_assigned_at_once_and_empty_rows_ignored(): void
    {
        $first = $this->competition->passageGroups()->create(['nom' => 'Groupe 1', 'ordre' => 1]);
        $second = $this->competition->passageGroups()->create(['nom' => 'Groupe 2', 'ordre' => 2]);
        $bar70 = $this->competition->bars()->create(['sexe' => 'F', 'charge' => 70])->id;
        $bar100 = $this->competition->bars()->create(['sexe' => 'F', 'charge' => 100])->id;

        $this->actingAs($this->user)->post('/admin/ordre-passage/categories/affecter', [
            'assignments' => [
                $this->category + ['passage_group_id' => $first->id],
                ['bar_id' => $bar70] + $this->category + ['passage_group_id' => $second->id],
                ['bar_id' => $bar100] + $this->category + ['passage_group_id' => ''],
            ],
        ])->assertSessionHas('success', '2 catégorie(s) affectée(s).');

        $this->assertSame(1, $first->categories()->count());
        $this->assertSame(1, $second->categories()->count());
        $this->assertSame(0, PassageGroupCategory::where('bar_id', $bar100)->count());
    }

    public function test_saving_without_any_group_chosen_is_refused(): void
    {
        $this->assignCategory(null)->assertSessionHas('error');
        $this->assertSame(0, PassageGroupCategory::count());
    }

    public function test_a_group_of_another_competition_is_rejected(): void
    {
        $foreign = Competition::factory()->create()->passageGroups()->create(['nom' => 'Ailleurs', 'ordre' => 1]);

        $this->assignCategory($foreign->id)->assertSessionHasErrors('assignments.0.passage_group_id');
        $this->assertSame(0, PassageGroupCategory::count());
    }

    public function test_moving_a_group_answers_in_json_for_background_requests(): void
    {
        $first = $this->competition->passageGroups()->create(['nom' => 'Groupe 1', 'ordre' => 1]);
        $second = $this->competition->passageGroups()->create(['nom' => 'Groupe 2', 'ordre' => 2]);

        $this->actingAs($this->user)
            ->postJson("/admin/ordre-passage/groupes/{$second->id}/up")
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertSame(['Groupe 2', 'Groupe 1'], $this->competition->passageGroups()->orderBy('ordre')->pluck('nom')->all());

        // Without JSON, the classic redirect still works.
        $this->actingAs($this->user)->post("/admin/ordre-passage/groupes/{$second->id}/down")->assertRedirect();
        $this->assertSame(['Groupe 1', 'Groupe 2'], $this->competition->passageGroups()->orderBy('ordre')->pluck('nom')->all());
    }

    public function test_moving_an_athlete_answers_in_json_and_explains_a_refusal(): void
    {
        $group = $this->competition->passageGroups()->create(['nom' => 'Groupe 1', 'ordre' => 1]);
        $group->categories()->create($this->category);
        $first = $this->athlete(['nom' => 'Premiere', 'ordre_passage' => 1]);
        $second = $this->athlete(['nom' => 'Seconde', 'ordre_passage' => 2]);

        $this->actingAs($this->user)->postJson("/admin/ordre-passage/{$second->id}/up")->assertOk();
        $this->assertTrue($second->fresh()->ordre_passage < $first->fresh()->ordre_passage);

        // A heavier bar in the same group: the bar order cannot be broken.
        $heavy = $this->competition->bars()->create(['sexe' => 'F', 'charge' => 70]);
        $group->categories()->create(['bar_id' => $heavy->id] + $this->category);
        $third = $this->athlete(['nom' => 'Lourde', 'bar_id' => $heavy->id]);

        $this->actingAs($this->user)->postJson("/admin/ordre-passage/{$third->id}/up")
            ->assertStatus(422)
            ->assertJsonPath('message', "L'ordre suit la barre : seul un athlète sur la même barre peut être échangé.");
    }
}
