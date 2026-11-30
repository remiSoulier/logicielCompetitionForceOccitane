<?php

namespace App\Services;

use App\Exceptions\DomainActionException;
use App\Models\Competition;
use Illuminate\Support\Facades\Session;

class CurrentCompetitionService
{
    private const SESSION_KEY = 'current_competition_id';

    /**
     * Resolve the competition a page works on:
     *
     * - a public screen address (/c/{code}/…) names it;
     * - an admin works in the competition they opened (« → » on the list),
     *   and only if they manage it: none otherwise;
     * - a device connected with an access code: the code's competition;
     * - others (régie accounts, former screen addresses, background
     *   commands): the one in session, else the competition in progress,
     *   else the most recently created one.
     */
    public function get(): ?Competition
    {
        // A competition's own screen address (/c/{code}/…) names it.
        $public = request()?->route('competitionPublique');
        if ($public instanceof Competition) {
            return $public;
        }

        if (auth()->user()?->isAdmin()) {
            return $this->opened();
        }

        // A device connected with an access code (régie, referee): its competition.
        if (! auth()->check() && $code = app(AccessCodeService::class)->current()) {
            return $code->competition;
        }

        $id = Session::get(self::SESSION_KEY);

        if ($id && $competition = Competition::find($id)) {
            return $competition;
        }

        return Competition::where('statut', 'en_cours')->latest('id')->first()
            ?? Competition::latest('id')->first();
    }

    /** The competition the logged-in admin opened, if they still manage it. */
    public function opened(): ?Competition
    {
        $id = Session::get(self::SESSION_KEY);
        $competition = $id ? Competition::find($id) : null;

        return $competition?->isManagedBy(auth()->user()) ? $competition : null;
    }

    public function getOrFail(): Competition
    {
        $competition = $this->get();

        if (! $competition) {
            throw new DomainActionException(auth()->user()?->isAdmin()
                ? 'Ouvrez d\'abord une compétition dans la liste des compétitions.'
                : 'Aucune compétition n\'a encore été créée.');
        }

        return $competition;
    }

    public function set(Competition $competition): void
    {
        Session::put(self::SESSION_KEY, $competition->id);
    }

    /** « ← Sortir » : back to the list of competitions. */
    public function leave(): void
    {
        Session::forget(self::SESSION_KEY);
    }
}
