<?php

namespace App\Support;

/**
 * Ready-made category grids of the federations, imported into a
 * competition (at its creation or from the Catégories page).
 *
 * Weight classes: [name, max kg (null: open-ended), reserved up to this
 * age (null: everyone)]; each class starts just above the previous one,
 * the first one has no minimum. Age classes: [name, min, max] (age reached
 * in the calendar year).
 */
class CategoryGrids
{
    public const GRIDS = [
        // IPF Technical Rulebook (1 March 2026), § 1.1-1.2; FFForce Règlement
        // sportif 2026, art. 7 (ages) and 8 (« catégories de poids définies
        // dans le règlement IPF »). -53 / -43 kg: Sub-juniors and Juniors only.
        'ipf' => [
            'nom' => 'IPF / FFForce',
            'source' => 'Règlement technique IPF 2026 et règlement sportif FFForce 2026',
            'poids' => [
                'F' => [['-43 kg', 43, 23], ['-47 kg', 47, null], ['-52 kg', 52, null], ['-57 kg', 57, null], ['-63 kg', 63, null],
                    ['-69 kg', 69, null], ['-76 kg', 76, null], ['-84 kg', 84, null], ['+84 kg', null, null]],
                'M' => [['-53 kg', 53, 23], ['-59 kg', 59, null], ['-66 kg', 66, null], ['-74 kg', 74, null], ['-83 kg', 83, null],
                    ['-93 kg', 93, null], ['-105 kg', 105, null], ['-120 kg', 120, null], ['+120 kg', null, null]],
            ],
            'ages' => [
                ['Subjunior', 14, 18], ['Junior', 19, 23], ['Senior', 24, 39],
                ['Master 1', 40, 49], ['Master 2', 50, 59], ['Master 3', 60, 69], ['Master 4', 70, null],
            ],
        ],
    ];

    /** @return array<string, string> key => name */
    public static function options(): array
    {
        return array_map(fn (array $grid) => $grid['nom'], self::GRIDS);
    }
}
