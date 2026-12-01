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
            'age_au_jour' => false,
        ],
        // Règles techniques des compétitions WRPF, révision du 5 octobre 2026,
        // § 1.3 (ages, counted on the day of the competition) and 1.4.
        'wrpf' => [
            'nom' => 'WRPF',
            'source' => 'Règles techniques WRPF, révision 05.10.2026',
            'poids' => [
                'F' => [['-44 kg', 44, null], ['-48 kg', 48, null], ['-52 kg', 52, null], ['-56 kg', 56, null], ['-60 kg', 60, null],
                    ['-67,5 kg', 67.5, null], ['-75 kg', 75, null], ['-82,5 kg', 82.5, null], ['-90 kg', 90, null], ['+90 kg', null, null]],
                'M' => [['-52 kg', 52, null], ['-56 kg', 56, null], ['-60 kg', 60, null], ['-67,5 kg', 67.5, null], ['-75 kg', 75, null],
                    ['-82,5 kg', 82.5, null], ['-90 kg', 90, null], ['-100 kg', 100, null], ['-110 kg', 110, null], ['-125 kg', 125, null],
                    ['-140 kg', 140, null], ['+140 kg', null, null]],
            ],
            'ages' => [
                ['Jeunes 14-16', 14, 16], ['Jeunes 17-19', 17, 19], ['Junior', 20, 23], ['Open', 24, 39],
                ['Master 1', 40, 49], ['Master 2', 50, 59], ['Master 3', 60, 69], ['Master 4', 70, 79], ['Master 5', 80, null],
            ],
            'age_au_jour' => true,
        ],
    ];

    /** @return array<string, string> key => name */
    public static function options(): array
    {
        return array_map(fn (array $grid) => $grid['nom'], self::GRIDS);
    }
}
