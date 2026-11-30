<?php

namespace App\Http\Controllers;

use App\Services\CurrentCompetitionService;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * « Connecter un appareil » : the addresses of every screen with a QR code,
 * to open them on tablets, TVs and phones without typing. Printable.
 */
class AppareilsController extends Controller
{
    private const LOCAL_HOSTS = ['localhost', '127.0.0.1', '::1', '[::1]'];

    public function __construct(private CurrentCompetitionService $currentCompetitionService) {}

    public function show(Request $request): View
    {
        $base = $this->networkBase($request);

        // The screens of the competition, at its own addresses (/c/{code}/…).
        $competition = $this->currentCompetitionService->get();
        $screen = fn (string $name, array $parameters = []) => $competition
            ? parse_url($competition->publicRoute($name, $parameters), PHP_URL_PATH)
            : '/'.$name;

        $pages = [
            ['titre' => 'Régie', 'pour' => 'Tablettes de comptage (connexion requise)', 'chemin' => '/regie'],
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

        // IPF: the referees' page, opened without an account through a
        // secret link (keep this QR code for the referees only).
        if ($competition?->isIpf()) {
            $pages[] = [
                'titre' => 'Arbitres',
                'pour' => $competition->nombre_arbitres.' arbitre'.($competition->nombre_arbitres > 1 ? 's' : '').' : à scanner par les arbitres seulement',
                'chemin' => '/arbitre/acces/'.$competition->refereeToken(),
                'arbitres' => true,
            ];
        }

        $withQr = fn (array $page) => $page + ['url' => $base.$page['chemin'], 'qr' => $base ? $this->qr($base.$page['chemin']) : null];

        // The public online page: a QR code to stick up for the audience.
        $online = config('services.classement_en_ligne.url');
        $publicPage = $online ? preg_replace('#/api/classement/?$#', '/', $online) : null;

        return view('appareils.show', [
            'base' => $base,
            'pages' => array_map($withQr, $pages),
            'obs' => array_map(fn (array $page) => $page + ['url' => $base.$page['chemin']], $obs),
            'public' => $publicPage ? ['url' => $publicPage, 'qr' => $this->qr($publicPage)] : null,
            'fromLocalhost' => in_array($request->getHost(), self::LOCAL_HOSTS, true),
        ]);
    }

    /**
     * « http://192.168.1.32:8000 » : the address the other devices must use.
     * Opened from another device, the address it used; opened on the server
     * itself (localhost), the one given by the launcher or .env; otherwise
     * none (a localhost QR code would be useless on a tablet).
     */
    private function networkBase(Request $request): ?string
    {
        if (! in_array($request->getHost(), self::LOCAL_HOSTS, true)) {
            return rtrim($request->getSchemeAndHttpHost(), '/');
        }

        $address = trim((string) config('services.reseau_local.adresse'));

        if ($address === '') {
            return null;
        }

        return str_contains($address, '://')
            ? rtrim($address, '/')
            : 'http://'.$address.(str_contains($address, ':') ? '' : ':'.$request->getPort());
    }

    private function qr(string $url): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd));

        // Without the XML header, to be inlined in the page.
        return preg_replace('/^<\?xml[^>]*>\s*/', '', $writer->writeString($url));
    }
}
