<?php

namespace Tests\Feature;

use App\Models\Athlete;
use App\Models\Competition;
use App\Models\User;
use App\Services\CategoryService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Federation category grids: created with a competition or imported (added
 * to the existing categories); IPF classes reserved to the young.
 */
class CategoryGridTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
    }

    public function test_a_competition_created_with_the_ipf_grid(): void
    {
        $this->actingAs($this->admin)->post('/admin/competitions', [
            'nom' => 'Open IPF', 'date' => '2027-03-14', 'format' => 'force_3', 'grille' => 'ipf',
        ])->assertRedirect('/admin');

        $competition = Competition::where('nom', 'Open IPF')->firstOrFail();
        $this->assertSame(
            ['-43 kg', '-47 kg', '-52 kg', '-57 kg', '-63 kg', '-69 kg', '-76 kg', '-84 kg', '+84 kg'],
            $competition->weightCategories()->where('sexe', 'F')->orderBy('ordre')->pluck('nom')->all(),
        );
        $this->assertSame(
            ['Subjunior', 'Junior', 'Senior', 'Master 1', 'Master 2', 'Master 3', 'Master 4'],
            $competition->ageCategories()->orderBy('ordre')->pluck('nom')->all(),
        );
        $m59 = $competition->weightCategories()->where(['sexe' => 'M', 'nom' => '-59 kg'])->first();
        $this->assertNull($m59->poids_min); // open to a Senior of 50 kg
        $m66 = $competition->weightCategories()->where(['sexe' => 'M', 'nom' => '-66 kg'])->first();
        $this->assertEquals(59.01, (float) $m66->poids_min);
        $this->assertSame(23, $competition->weightCategories()->where(['sexe' => 'M', 'nom' => '-53 kg'])->value('age_max'));
        $this->assertNull($competition->weightCategories()->where(['sexe' => 'M', 'nom' => '+120 kg'])->value('poids_max'));
    }

    public function test_the_young_only_class_goes_to_juniors_and_subjuniors(): void
    {
        $this->actingAs($this->admin)->post('/admin/competitions', ['nom' => 'Open', 'date' => '2027-03-14', 'format' => 'force_3', 'grille' => 'ipf']);
        $competition = Competition::where('nom', 'Open')->firstOrFail();
        $service = app(CategoryService::class);

        // Junior (22 in 2027), 50 kg: -53 kg; Senior (30), 50 kg: -59 kg.
        $this->assertSame('-53 kg', $service->tryDetectCategory(50, 'M', Carbon::parse('2005-06-01'), $competition)['weight_category']->nom);
        $this->assertSame('-59 kg', $service->tryDetectCategory(50, 'M', Carbon::parse('1997-06-01'), $competition)['weight_category']->nom);
        $this->assertSame('-59 kg', $service->tryDetectCategory(55, 'M', Carbon::parse('2005-06-01'), $competition)['weight_category']->nom);
        $this->assertSame('Junior', $service->tryDetectCategory(55, 'M', Carbon::parse('2005-06-01'), $competition)['age_category']->nom);
        $this->assertSame('Master 2', $service->tryDetectCategory(80, 'F', Carbon::parse('1975-01-01'), $competition)['age_category']->nom);
    }

    public function test_importing_adds_to_the_existing_categories_and_recategorises(): void
    {
        $competition = Competition::factory()->create(['user_id' => $this->admin->id, 'date' => '2027-03-14']);
        $this->actingAs($this->admin)->post("/admin/competitions/{$competition->id}/entrer");
        $competition->weightCategories()->create(['sexe' => 'F', 'nom' => '-63 kg', 'poids_min' => 57.01, 'poids_max' => 63, 'ordre' => 0]);
        $competition->ageCategories()->create(['nom' => 'Vétéran', 'age_min' => 80, 'age_max' => null, 'ordre' => 0]);
        $athlete = Athlete::factory()->create([
            'competition_id' => $competition->id, 'sexe' => 'F', 'poids' => 60, 'date_naissance' => '1995-04-15',
        ]);

        $this->actingAs($this->admin)->get('/admin/categories')->assertOk()->assertSee('Importer une grille de fédération')->assertSee('IPF / FFForce');
        $this->actingAs($this->admin)->post('/admin/categories/grille', ['grille' => 'ipf'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, '17 catégorie(s) de poids et 7 d\'âge ajoutée(s)') && str_contains($m, '1 athlète(s) recatégorisé(s)'));

        // The existing -63 kg is kept (not duplicated), the custom one too.
        $this->assertSame(1, $competition->weightCategories()->where(['sexe' => 'F', 'nom' => '-63 kg'])->count());
        $this->assertTrue($competition->ageCategories()->where('nom', 'Vétéran')->exists());
        $athlete->refresh();
        $this->assertSame('-63 kg', $athlete->weightCategory->nom);
        $this->assertSame('Senior', $athlete->ageCategory->nom);

        // Importing again adds nothing.
        $this->actingAs($this->admin)->post('/admin/categories/grille', ['grille' => 'ipf'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, '0 catégorie(s) de poids et 0 d\'âge'));
        $this->actingAs($this->admin)->post('/admin/categories/grille', ['grille' => 'inconnue'])->assertSessionHasErrors('grille');
    }

    public function test_the_organiser_sets_a_young_only_class_by_hand(): void
    {
        $competition = Competition::factory()->create(['user_id' => $this->admin->id]);
        $this->actingAs($this->admin)->post("/admin/competitions/{$competition->id}/entrer");

        $this->actingAs($this->admin)->post('/admin/categories/weight', ['sexe' => 'M', 'nom' => '-53 kg', 'poids_max' => 53, 'age_max' => 23])
            ->assertSessionHas('success');
        $this->assertSame(23, $competition->weightCategories()->value('age_max'));
    }
}
