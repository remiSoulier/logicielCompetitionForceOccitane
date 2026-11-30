<?php

namespace App\Services;

use App\Exceptions\DomainActionException;
use App\Models\Competition;
use Illuminate\Support\Facades\Session;

class CurrentCompetitionService
{
    private const SESSION_KEY = 'current_competition_id';

    /**
     * Resolve the competition that admin/régie/live/classement screens should
     * operate on: the one named by a public screen address (/c/{code}/…),
     * else the one explicitly selected in session if it still exists,
     * otherwise the competition currently "en_cours", otherwise the most
     * recently created one.
     */
    public function get(): ?Competition
    {
        // A competition's own screen address (/c/{code}/…) names it.
        $public = request()?->route('competitionPublique');
        if ($public instanceof Competition) {
            return $public;
        }

        $id = Session::get(self::SESSION_KEY);

        if ($id && $competition = Competition::find($id)) {
            return $competition;
        }

        return Competition::where('statut', 'en_cours')->latest('id')->first()
            ?? Competition::latest('id')->first();
    }

    public function getOrFail(): Competition
    {
        $competition = $this->get();

        if (! $competition) {
            throw new DomainActionException('Aucune compétition n\'a encore été créée.');
        }

        return $competition;
    }

    public function set(Competition $competition): void
    {
        Session::put(self::SESSION_KEY, $competition->id);
    }
}
