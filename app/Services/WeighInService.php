<?php

namespace App\Services;

use App\Exceptions\DomainActionException;
use App\Models\Athlete;
use App\Models\Competition;
use Illuminate\Support\Facades\DB;

/**
 * IPF weigh-in: lot numbers and first attempts.
 */
class WeighInService
{
    /** IPF: attempts in multiples of 2.5 kg (record attempts aside). */
    public const STEP = 2.5;

    public const MAX_CHARGE = 600;

    /**
     * Declare (or clear, with null) the first attempt of a lift. The weight
     * must be a multiple of 2.5 kg and at least the empty bar with collars.
     */
    public function setOpener(Athlete $athlete, string $lift, ?float $charge): void
    {
        $competition = $athlete->competition;

        if (! in_array($lift, $competition->lifts(), true)) {
            throw new DomainActionException('Ce mouvement ne fait pas partie de la compétition.');
        }

        if ($charge !== null) {
            $this->assertValidCharge($charge, $competition);
        }

        $attempt = $athlete->attempts()->firstOrNew(['mouvement' => $lift, 'numero' => 1]);

        if ($attempt->exists && $attempt->statut !== 'a_venir') {
            throw new DomainActionException('Ce premier essai est déjà passé : il ne peut plus changer.');
        }

        $attempt->charge = $charge;
        $attempt->save();
    }

    public function assertValidCharge(float $charge, Competition $competition): void
    {
        $hundredths = (int) round($charge * 100);

        if ($hundredths % (int) round(self::STEP * 100) !== 0) {
            throw new DomainActionException('La charge doit être un multiple de 2,5 kg.');
        }

        $minimum = (float) $competition->poids_barre + 2 * (float) $competition->poids_collier;
        if ($charge < $minimum) {
            throw new DomainActionException('La charge ne peut pas être inférieure à la barre avec ses colliers ('.self::format($minimum).' kg).');
        }

        if ($charge > self::MAX_CHARGE) {
            throw new DomainActionException('Charge trop lourde (maximum '.self::MAX_CHARGE.' kg).');
        }
    }

    /**
     * Give a lot number to every athlete who has none (forfaits aside), at
     * random among the free numbers. Numbers already given are kept: the draw
     * can be run again after a late registration. Returns how many athletes
     * got a number.
     */
    public function drawLots(Competition $competition): int
    {
        return DB::transaction(function () use ($competition) {
            $athletes = $competition->athletes()->where('statut', '!=', 'forfait')->lockForUpdate()->get();
            $used = $competition->athletes()->whereNotNull('numero_tirage')->pluck('numero_tirage')->all();
            $without = $athletes->whereNull('numero_tirage')->shuffle()->values();

            $free = array_values(array_diff(range(1, max(count($used) + $without->count(), 1)), $used));
            shuffle($free);

            foreach ($without as $index => $athlete) {
                $athlete->update(['numero_tirage' => $free[$index]]);
            }

            return $without->count();
        });
    }

    public static function format(float $kg): string
    {
        return rtrim(rtrim(number_format($kg, 2, ',', ''), '0'), ',');
    }
}
