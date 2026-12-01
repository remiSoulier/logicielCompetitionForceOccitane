<?php

namespace App\Http\Middleware;

use App\Models\AccessCode;
use App\Services\AccessCodeService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The régie: an organiser's account (in the competition they opened), or a
 * device connected with a table access code (to the code's competition
 * only). « acces.regie:regie,feuille » limits a route to those code roles:
 * the match sheet cannot start or judge an attempt, the platform régie
 * cannot declare one. A « Jury » code opens the jury page only.
 */
class EnsureRegieAccess
{
    public function __construct(private AccessCodeService $accessCodeService) {}

    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        if ($request->user()) {
            return $next($request);
        }

        $code = $this->accessCodeService->current();
        if ($code?->isStaff()) {
            if (in_array($code->role, $roles ?: AccessCode::TABLE_ROLES, true)) {
                return $next($request);
            }

            // A table code on a page of the other half: back to its own page.
            abort_if($request->expectsJson(), 403, 'Ce poste de la table ne fait pas cette action.');

            return redirect()->route($code->homeRoute());
        }

        if ($request->expectsJson()) {
            abort(401, 'Connexion requise : compte du staff ou code d\'accès régie.');
        }

        return redirect()->route('acces');
    }
}
