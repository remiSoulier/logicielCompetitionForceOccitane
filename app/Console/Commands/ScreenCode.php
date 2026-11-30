<?php

namespace App\Console\Commands;

use App\Models\Competition;
use Illuminate\Console\Command;

/**
 * For the launchers: the public code and name of the competition the
 * screens should show (the one in progress, else the last created), so
 * they print its own addresses (/c/{code}/live…). Prints nothing when
 * there is no competition.
 */
class ScreenCode extends Command
{
    protected $signature = 'fo:code-ecrans';

    protected $description = 'Code public et nom de la compétition en cours (pour les adresses des écrans)';

    public function handle(): int
    {
        $competition = Competition::where('statut', 'en_cours')->latest('id')->first()
            ?? Competition::latest('id')->first();

        if ($competition) {
            $this->line($competition->code_public."\t".$competition->nom);
        }

        return self::SUCCESS;
    }
}
