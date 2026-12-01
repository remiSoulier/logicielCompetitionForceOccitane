<?php

namespace App\Console\Commands;

use App\Services\OnlineRankingPublisher;
use Illuminate\Console\Command;

/**
 * Keeps the online ranking page up to date. Started by
 * scripts/demarrer-competition.sh when CLASSEMENT_EN_LIGNE_URL is set.
 */
class PublishOnlineRanking extends Command
{
    protected $signature = 'fo:publier-classement
                            {--boucle : Publier en continu, dès que le classement change}
                            {--intervalle=5 : Secondes entre deux vérifications (avec --boucle)}
                            {--vider : Vider tout le site en ligne}';

    protected $description = 'Publie le classement des compétitions « en ligne », une page par compétition';

    public function handle(OnlineRankingPublisher $publisher): int
    {
        if (! $publisher->isConfigured()) {
            $this->error('Page en ligne non configurée : renseigner CLASSEMENT_EN_LIGNE_URL et CLASSEMENT_EN_LIGNE_TOKEN dans .env.');

            return self::FAILURE;
        }

        if ($this->option('vider')) {
            $publisher->clear();
            $this->info('Site en ligne vidé.');

            return self::SUCCESS;
        }

        if (! $this->option('boucle')) {
            $result = $publisher->tick();
            str_starts_with($result, 'echec') ? $this->error($result)
                : $this->info($result === 'aucune' ? 'Aucune compétition à publier (bouton « Publier en ligne » du tableau de bord).' : "Classement : {$result}.");

            return str_starts_with($result, 'echec') ? self::FAILURE : self::SUCCESS;
        }

        $this->info('Publication du classement en ligne ('.config('services.classement_en_ligne.url').').');
        $interval = max(1, (int) $this->option('intervalle'));
        $failing = false;

        // Never stops on an error: the hall's internet may come and go.
        while (true) {
            $result = $publisher->tick();
            // Heure de la salle (l'application stocke en UTC).
            $time = now('Europe/Paris')->format('H:i:s');

            if (str_starts_with($result, 'echec')) {
                if (! $failing) {
                    $this->warn("{$time} Page en ligne injoignable, nouvel essai toutes les {$interval} s ({$result}).");
                }
                $failing = true;
            } else {
                if ($failing) {
                    $this->info("{$time} Page en ligne de nouveau joignable.");
                }
                if ($result === 'publie') {
                    $this->line("{$time} Classement en ligne mis à jour.");
                }
                $failing = false;
            }

            sleep($interval);
        }
    }
}
