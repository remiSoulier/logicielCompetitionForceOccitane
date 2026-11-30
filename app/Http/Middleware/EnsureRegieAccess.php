<?php

namespace App\Http\Middleware;

use App\Models\AccessCode;
use App\Services\AccessCodeService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The régie: an organiser's account (in the competition they opened), or a
 * device connected with a régie access code (to the code's competition only).
 */
class EnsureRegieAccess
{
    public function __construct(private AccessCodeService $accessCodeService) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() || $this->accessCodeService->current()?->role === AccessCode::ROLE_REGIE) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(401, 'Connexion requise : compte du staff ou code d\'accès régie.');
        }

        return redirect()->route('acces');
    }
}
