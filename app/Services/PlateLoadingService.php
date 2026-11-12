<?php

namespace App\Services;

use App\Models\Competition;

/**
 * Plates to load on EACH side of the bar for a given charge, with the IPF
 * colours the loaders know: as few plates as possible, heaviest first.
 */
class PlateLoadingService
{
    /** Competition plates, heaviest first: kg => colour. */
    public const PLATES = [
        '25' => 'rouge',
        '20' => 'bleu',
        '15' => 'jaune',
        '10' => 'vert',
        '5' => 'blanc',
        '2.5' => 'noir',
        '1.25' => 'chrome',
        '0.5' => 'chrome',
        '0.25' => 'chrome',
    ];

    /**
     * Each entry: kg, couleur, nombre (per side). "possible" is false when the
     * charge is lighter than bar + collars or cannot be made with the plates;
     * "reste" is then the weight per side that could not be loaded.
     */
    public function perSide(float $charge, Competition $competition): array
    {
        // In hundredths of a kilo: no floating point surprises (102.5 kg…).
        $bar = (int) round((float) $competition->poids_barre * 100);
        $collars = (int) round((float) $competition->poids_collier * 100) * 2;
        $total = (int) round($charge * 100) - $bar - $collars;

        $plates = [];
        $remaining = intdiv(max($total, 0), 2);

        foreach (self::PLATES as $kg => $colour) {
            $weight = (int) round((float) $kg * 100);
            $count = intdiv($remaining, $weight);
            $remaining -= $count * $weight;
            $plates[] = ['kg' => (float) $kg, 'couleur' => $colour, 'nombre' => $count];
        }

        $remaining += $total > 0 ? $total % 2 : 0;

        return [
            'disques' => $plates,
            'possible' => $total >= 0 && $remaining === 0,
            'reste' => $total < 0 ? $total / 200 : $remaining / 100,
        ];
    }
}
