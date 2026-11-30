<?php

namespace App\Services;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;

/**
 * QR codes of the addresses to open on tablets, TVs and phones, with the
 * address the other devices of the network must use.
 */
class QrCodeService
{
    private const LOCAL_HOSTS = ['localhost', '127.0.0.1', '::1', '[::1]'];

    /**
     * « http://192.168.1.32:8000 » : the address the other devices must use.
     * Opened from another device, the address it used; opened on the server
     * itself (localhost), the one given by the launcher or .env; otherwise
     * none (a localhost QR code would be useless on a tablet).
     */
    public function networkBase(Request $request): ?string
    {
        if (! $this->fromLocalhost($request)) {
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

    public function fromLocalhost(Request $request): bool
    {
        return in_array($request->getHost(), self::LOCAL_HOSTS, true);
    }

    /** Inline SVG (without the XML header). */
    public function svg(string $url, int $size = 200): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd));

        return preg_replace('/^<\?xml[^>]*>\s*/', '', $writer->writeString($url));
    }
}
