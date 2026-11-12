<?php

namespace Tests\Unit;

use App\Models\AgeCategory;
use App\Models\Athlete;
use App\Models\Bar;
use App\Models\Competition;
use App\Models\PassageGroup;
use App\Models\WeightCategory;
use App\Services\CompetitionService;
use App\Services\PassageOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PassageOrderServiceTest extends TestCase
{
    use RefreshDatabase;

    private Competition $competition;

    private WeightCategory $weight;

    private AgeCategory $age;

    private Bar $bar80;

    private Bar $bar100;

    protected function setUp(): void
    {
        parent::setUp();

        $this->competition = Competition::factory()->create(['statut' => 'en_cours']);
        $this->weight = $this->competition->weightCategories()->create(['sexe' => 'M', 'nom' => '-83 kg', 'ordre' => 0]);
        $this->age = $this->competition->ageCategories()->create(['nom' => 'Senior', 'ordre' => 0]);
        $this->bar80 = $this->competition->bars()->create(['sexe' => 'M', 'charge' => 80]);
        $this->bar100 = $this->competition->bars()->create(['sexe' => 'M', 'charge' => 100]);
    }

    private function athlete(string $nom, Bar $bar, array $attributes = []): Athlete
    {
        return Athlete::factory()->create(array_merge([
            'competition_id' => $this->competition->id,
            'nom' => $nom,
            'sexe' => 'M',
            'weight_category_id' => $this->weight->id,
            'age_category_id' => $this->age->id,
            'bar_id' => $bar->id,
            'ordre_passage' => 1,
        ], $attributes));
    }

    private function group(string $nom, int $ordre): PassageGroup
    {
        return $this->competition->passageGroups()->create(['nom' => $nom, 'ordre' => $ordre]);
    }

    private function assign(PassageGroup $group, Bar $bar): void
    {
        $group->categories()->create([
            'bar_id' => $bar->id,
            'weight_category_id' => $this->weight->id,
            'age_category_id' => $this->age->id,
        ]);
    }

    private function orderedNames(): array
    {
        return app(PassageOrderService::class)->orderedAthletes($this->competition->fresh())->pluck('nom')->all();
    }

    public function test_groups_pass_in_order_and_ungrouped_athletes_come_last(): void
    {
        $second = $this->group('Groupe B', 2);
        $first = $this->group('Groupe A', 1);
        $this->assign($second, $this->bar100);
        $this->assign($first, $this->bar80);

        $this->athlete('SansGroupe', $this->bar80, ['weight_category_id' => null]);
        $this->athlete('Lourd', $this->bar100);
        $this->athlete('Leger', $this->bar80);

        $this->assertSame(['Leger', 'Lourd', 'SansGroupe'], $this->orderedNames());
    }

    public function test_inside_a_group_the_lightest_bar_passes_first_then_the_manual_order(): void
    {
        $group = $this->group('Groupe A', 1);
        $this->assign($group, $this->bar80);
        $this->assign($group, $this->bar100);

        $this->athlete('Lourd', $this->bar100, ['ordre_passage' => 1]);
        $this->athlete('LegerDeux', $this->bar80, ['ordre_passage' => 3]);
        $this->athlete('LegerUn', $this->bar80, ['ordre_passage' => 2]);

        $this->assertSame(['LegerUn', 'LegerDeux', 'Lourd'], $this->orderedNames());
    }

    public function test_an_individual_assignment_wins_over_the_category_group(): void
    {
        $regular = $this->group('Groupe A', 1);
        $primeTime = $this->group('Prime time', 2);
        $this->assign($regular, $this->bar100);

        $star = $this->athlete('Star', $this->bar100, ['passage_group_id' => $primeTime->id]);
        $this->athlete('Autre', $this->bar100);

        $plan = app(PassageOrderService::class)->plan($this->competition->fresh());

        $this->assertSame(['Autre'], $plan[0]['athletes']->pluck('nom')->all());
        $this->assertSame(['Star'], $plan[1]['athletes']->pluck('nom')->all());
        $this->assertSame('individuel', $plan[1]['assignments'][$star->id]);
    }

    public function test_the_next_athlete_follows_the_groups(): void
    {
        $first = $this->group('Groupe A', 1);
        $second = $this->group('Groupe B', 2);
        $this->assign($first, $this->bar100);
        $this->assign($second, $this->bar80);

        // Lighter bar and earlier registration, but in the second group.
        $this->athlete('DeuxiemeGroupe', $this->bar80, ['ordre_passage' => 1]);
        $this->athlete('PremierGroupe', $this->bar100, ['ordre_passage' => 99]);

        $next = app(CompetitionService::class)->getNextAthlete($this->competition->fresh());

        $this->assertSame('PremierGroupe', $next->nom);
    }

    public function test_forfaits_are_left_out_of_the_order(): void
    {
        $this->athlete('Present', $this->bar80);
        $this->athlete('Forfait', $this->bar80, ['statut' => 'forfait']);

        $this->assertSame(['Present'], $this->orderedNames());
    }
}
