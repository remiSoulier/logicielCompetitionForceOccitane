<?php

namespace App\Console\Commands;

use App\Models\Competition;
use App\Services\OnlineRankingPublisher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\select;

/**
 * Personal data of the athletes is only needed for the competition itself.
 * Once it is closed, this command either anonymises the athletes (results,
 * bars and categories stay available for the record) or deletes them.
 */
class PurgeAthleteData extends Command
{
    protected $signature = 'fo:purger-donnees
                            {competition? : Identifiant de la compétition terminée}
                            {--supprimer : Supprimer les athlètes et leurs passages au lieu de les anonymiser}';

    protected $description = 'Anonymise (ou supprime) les données personnelles des athlètes d\'une compétition terminée';

    public function handle(OnlineRankingPublisher $publisher): int
    {
        $competition = $this->resolveCompetition();

        if (! $competition) {
            return self::FAILURE;
        }

        if (! $competition->isTerminee()) {
            $this->error("« {$competition->nom} » n'est pas terminée : clôture-la avant de purger ses données.");

            return self::FAILURE;
        }

        $count = $competition->athletes()->count();
        $delete = (bool) $this->option('supprimer');
        $action = $delete
            ? "SUPPRIMER {$count} athlète(s) et tous leurs passages"
            : "anonymiser {$count} athlète(s) (noms, clubs, jour et mois de naissance ; résultats conservés)";

        if (! confirm("« {$competition->nom} » : {$action} ? C'est irréversible.", default: false)) {
            $this->info('Rien n\'a été modifié.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($competition, $delete) {
            if ($delete) {
                $competition->platform()->update(['athlete_en_cours_id' => null, 'essai_en_cours_id' => null]);
                $competition->athletes()->delete();

                return;
            }

            $competition->athletes()->orderBy('id')->get()->each(function ($athlete, int $index) {
                $athlete->update([
                    'prenom' => 'Athlète',
                    'nom' => sprintf('n° %03d', $index + 1),
                    // Only the birth year is kept: it is what the age category relies on.
                    'date_naissance' => $athlete->date_naissance->year.'-01-01',
                    'club' => null,
                ]);
            });
        });

        $this->info($delete ? "{$count} athlète(s) supprimé(s)." : "{$count} athlète(s) anonymisé(s).");

        // The online ranking page still shows the names: remove it too.
        $competition->update(['en_ligne' => false]);
        if ($publisher->isConfigured()) {
            rescue(
                function () use ($publisher, $competition) {
                    $publisher->unpublish($competition);
                    $this->info('Page de classement en ligne retirée.');
                },
                fn () => $this->warn('La page de classement en ligne n\'a pas pu être retirée : elle le sera dès que la publication en ligne tournera avec internet.'),
                report: false,
            );
        }

        return self::SUCCESS;
    }

    private function resolveCompetition(): ?Competition
    {
        if ($id = $this->argument('competition')) {
            $competition = Competition::find($id);

            if (! $competition) {
                $this->error("Aucune compétition n° {$id}.");
            }

            return $competition;
        }

        $closed = Competition::where('statut', 'terminee')->orderByDesc('date')->get();

        if ($closed->isEmpty()) {
            $this->error('Aucune compétition terminée : rien à purger.');

            return null;
        }

        $id = select(
            label: 'Compétition à purger',
            options: $closed->mapWithKeys(fn (Competition $c) => [$c->id => "{$c->nom} ({$c->date?->format('d/m/Y')})"])->all(),
        );

        return $closed->firstWhere('id', $id);
    }
}
