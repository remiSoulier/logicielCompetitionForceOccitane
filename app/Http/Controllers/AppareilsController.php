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

        $pages = [
            ['titre' => 'Régie', 'pour' => 'Tablettes de la table : se connecter avec un code d\'accès', 'chemin' => '/acces'],
            ['titre' => 'Écran salle', 'pour' => 'TV face au public', 'chemin' => $screen('live')],
            ['titre' => 'Chargeurs', 'pour' => 'Écran près du banc', 'chemin' => $screen('chargeurs')],
            ['titre' => 'Salle de chauffe', 'pour' => 'Ordre de passage des prochains athlètes', 'chemin' => $screen('chauffe')],
            ['titre' => 'Classement', 'pour' => 'Écran classement, zone d\'échauffement', 'chemin' => $screen('classement')],
            ['titre' => 'Administration', 'pour' => 'Pesée, table de marque (connexion requise)', 'chemin' => '/admin'],
        ];
        $obs = [
            ['titre' => 'Préparation', 'chemin' => $screen('ecran', ['mode' => 'preparation'])],
            ['titre' => 'Passage (bandeau)', 'chemin' => $screen('ecran', ['mode' => 'passage'])],
            ['titre' => 'Pause', 'chemin' => $screen('ecran', ['mode' => 'pause'])],
        ];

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
