<?php

namespace App\Http\Middleware;

use App\Events\CompetitionUpdated;
use App\Services\CurrentCompetitionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * After a change to the passage order (groups, manual order, forfait),
 * tell the live screens to refresh: the warm-up room and the loaders follow
 * the new order at once instead of at their next 30-second poll.
 */
class BroadcastOrderChange
{
    public function __construct(private CurrentCompetitionService $currentCompetitionService) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->isMethodSafe() && $response->getStatusCode() < 400) {
            $competition = $this->currentCompetitionService->get();

            if ($competition?->isEnCours()) {
                rescue(fn () => CompetitionUpdated::dispatch($competition));
            }
        }

        return $response;
    }
}
