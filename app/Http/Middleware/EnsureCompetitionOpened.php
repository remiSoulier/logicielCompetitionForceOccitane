<?php

namespace App\Http\Middleware;

use App\Services\CurrentCompetitionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pages of a competition (athletes, weigh-in, régie…): an admin must have
 * opened a competition from the list first. Other accounts (régie) keep
 * working on the competition in progress.
 */
class EnsureCompetitionOpened
{
    public function __construct(private CurrentCompetitionService $currentCompetitionService) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->isAdmin() || $this->currentCompetitionService->opened()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(409, 'Ouvrez d\'abord une compétition dans la liste des compétitions.');
        }

        return redirect()->route('admin.competitions.index')
            ->with('error', 'Choisissez une compétition (bouton →) pour y entrer.');
    }
}
