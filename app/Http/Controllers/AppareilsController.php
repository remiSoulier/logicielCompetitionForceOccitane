<?php

namespace App\Http\Controllers;

use App\Models\Competition;
use App\Services\CurrentCompetitionService;
use App\Services\QrCodeService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * « Connecter un appareil » : the addresses of every screen with a QR code,
 * to open them on tablets, TVs and phones without typing. Printable. The
 * régie and the referees connect with access codes (page Accès).
 */
class AppareilsController extends Controller
{
    public function __construct(
        private CurrentCompetitionService $currentCompetitionService,
        private QrCodeService $qrCodeService,
    ) {}

    public function show(Request $request): View
    {
        $base = $this->qrCodeService->networkBase($request);

        // The screens of the competition, at its own addresses (/c/{code}/…).
        $competition = $this->currentCompetitionService->get();
        $screen = fn (string $name, array $parameters = []) => $competition
            ? parse_url($competition->publicRoute($name, $parameters), PHP_URL_PATH)
            : '/'.$name;

        // Several platforms: the screens of each one (/c/{code}/p/{n}/…); the ranking is shared.
        $platforms = $competition ? $competition->plateaux()->get() : collect();
        $several = $platforms->count() > 1;
        $platformScreen = fn ($platform, string $name, array $parameters = []) => $platform
            ? parse_url($platform->publicRoute($name, $parameters), PHP_URL_PATH)
            : $screen($name, $parameters);
        $suffix = fn ($platform) => $several ? ' · '.$platform->nom : '';

        $pages = [['titre' => 'Régie', 'pour' => 'Tablettes de la table : se connecter avec un code d\'accès', 'chemin' => '/acces']];
        $obs = [];
        foreach ($platforms->isEmpty() ? [null] : $platforms as $platform) {
            array_push($pages,
                ['titre' => 'Écran salle'.($platform ? $suffix($platform) : ''), 'pour' => 'TV face au public', 'chemin' => $platformScreen($platform, 'live')],
                ['titre' => 'Chargeurs'.($platform ? $suffix($platform) : ''), 'pour' => 'Écran près du banc', 'chemin' => $platformScreen($platform, 'chargeurs')],
                ['titre' => 'Salle de chauffe'.($platform ? $suffix($platform) : ''), 'pour' => 'Ordre de passage des prochains athlètes', 'chemin' => $platformScreen($platform, 'chauffe')],
            );
            array_push($obs,
                ['titre' => 'Préparation'.($platform ? $suffix($platform) : ''), 'chemin' => $platformScreen($platform, 'ecran', ['mode' => 'preparation'])],
                ['titre' => 'Passage (bandeau)'.($platform ? $suffix($platform) : ''), 'chemin' => $platformScreen($platform, 'ecran', ['mode' => 'passage'])],
                ['titre' => 'Pause'.($platform ? $suffix($platform) : ''), 'chemin' => $platformScreen($platform, 'ecran', ['mode' => 'pause'])],
            );
        }
        array_push($pages,
            ['titre' => 'Classement', 'pour' => 'Écran classement, zone d\'échauffement', 'chemin' => $screen('classement')],
            ['titre' => 'Administration', 'pour' => 'Pesée, table de marque (connexion requise)', 'chemin' => '/admin'],
        );

        $withQr = fn (array $page) => $page + ['url' => $base.$page['chemin'], 'qr' => $base ? $this->qrCodeService->svg($base.$page['chemin']) : null];

        // The public online page: a QR code to stick up for the audience.
        // The competition's own page when it is published, else the site's home.
        $online = config('services.classement_en_ligne.url');
        $publicPage = ! $online ? null : ($competition?->en_ligne ? $competition->onlineUrl() : Competition::onlineSite($online));

        return view('appareils.show', [
            'base' => $base,
            'pages' => array_map($withQr, $pages),
            'obs' => array_map(fn (array $page) => $page + ['url' => $base.$page['chemin']], $obs),
            'public' => $publicPage ? ['url' => $publicPage, 'qr' => $this->qrCodeService->svg($publicPage)] : null,
            'fromLocalhost' => $this->qrCodeService->fromLocalhost($request),
            'competition' => $competition,
        ]);
    }
}
