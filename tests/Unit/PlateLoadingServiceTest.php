<?php

namespace Tests\Unit;

use App\Models\Competition;
use App\Services\PlateLoadingService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PlateLoadingServiceTest extends TestCase
{
    /** Plates per side as "kg×count", heaviest first, empty ones left out. */
    private function load(float $charge, float $bar = 20, float $collar = 2.5): array
    {
        $result = (new PlateLoadingService)->perSide($charge, new Competition(['poids_barre' => $bar, 'poids_collier' => $collar]));

        return [
            collect($result['disques'])->filter(fn ($plate) => $plate['nombre'] > 0)->map(fn ($plate) => "{$plate['kg']}×{$plate['nombre']}")->values()->all(),
            $result['possible'],
            $result['reste'],
        ];
    }

    public static function charges(): array
    {
        return [
            'men 150 kg with collars' => [150, 20, 2.5, ['25×2', '10×1', '2.5×1']],
            'men 100 kg with collars' => [100, 20, 2.5, ['25×1', '10×1', '2.5×1']],
            'women 40 kg with collars' => [40, 20, 2.5, ['5×1', '2.5×1']],
            'women 40 kg without collars' => [40, 20, 0, ['10×1']],
            'half kilos' => [102.5, 20, 2.5, ['25×1', '10×1', '2.5×1', '1.25×1']],
            'empty bar' => [25, 20, 2.5, []],
            'a blue plate' => [210, 20, 0, ['25×3', '20×1']],
        ];
    }

    #[DataProvider('charges')]
    public function test_it_loads_as_few_plates_as_possible_on_each_side(float $charge, float $bar, float $collar, array $expected): void
    {
        $this->assertSame([$expected, true, 0], $this->load($charge, $bar, $collar));
    }

    public function test_the_five_big_plates_come_in_competition_colours(): void
    {
        $plates = (new PlateLoadingService)->perSide(100, new Competition(['poids_barre' => 20, 'poids_collier' => 0]))['disques'];

        $this->assertSame(
            ['rouge', 'bleu', 'jaune', 'vert', 'blanc'],
            array_column(array_slice($plates, 0, 5), 'couleur'),
        );
    }

    public function test_a_charge_lighter_than_bar_and_collars_cannot_be_loaded(): void
    {
        [, $possible, $rest] = $this->load(20);

        $this->assertFalse($possible);
        $this->assertSame(-2.5, $rest);
    }

    public function test_a_charge_the_plates_cannot_make_reports_what_is_missing(): void
    {
        [, $possible, $rest] = $this->load(100.2, 20, 0);

        $this->assertFalse($possible);
        $this->assertSame(0.1, $rest);
    }
}
