<?php

namespace App\Services;

use App\Models\Competition;
use App\Models\Platform;
use Illuminate\Support\Collection;

/**
 * The platform a request works on:
 * - a screen of a platform: its address (/c/{code}/p/{n}/…);
 * - a device connected with an access code: the code's platform (fixed);
 * - otherwise the one asked (« ?plateau=… », kept in the session for the
 *   organiser's next pages), or the one chosen before;
 * - the first platform by default.
 */
class CurrentPlatformService
{
    public const SESSION_KEY = 'plateau_courant';

    public function __construct(private AccessCodeService $accessCodeService) {}

    public function get(Competition $competition): Platform
    {
        // A platform's screen address: /c/{code}/p/{n}/…
        if (($number = request()->route('numero')) !== null) {
            return $competition->plateaux()->where('ordre', (int) $number)->first() ?? abort(404);
        }
        // /c/{code}/… without a number: always the first platform (a screen
        // does not follow the platform chosen in the régie of the same browser).
        if (request()->route('competitionPublique') !== null) {
            return $competition->platform();
        }

        $code = $this->accessCodeService->current();
        if ($code && $code->competition_id === $competition->id) {
            return ($code->plateau_id ? $competition->plateaux()->whereKey($code->plateau_id)->first() : null) ?? $competition->platform();
        }

        $asked = request()->query('plateau', request()->input('plateau'));
        if ($asked && ($platform = $competition->plateaux()->whereKey((int) $asked)->first())) {
            if (request()->hasSession()) {
                request()->session()->put(self::SESSION_KEY.'.'.$competition->id, $platform->id);
            }

            return $platform;
        }

        $chosen = request()->hasSession() ? request()->session()->get(self::SESSION_KEY.'.'.$competition->id) : null;

        return ($chosen ? $competition->plateaux()->whereKey($chosen)->first() : null) ?? $competition->platform();
    }

    /** Tabs to switch platform: for the organiser, when there are several (a code stays on its own). */
    public function choices(Competition $competition): Collection
    {
        if ($this->accessCodeService->current()) {
            return collect();
        }
        $platforms = $competition->plateaux()->get();

        return $platforms->count() > 1 ? $platforms : collect();
    }
}
