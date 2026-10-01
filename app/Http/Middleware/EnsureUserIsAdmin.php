<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Administration is reserved to "admin" accounts. A régie account is sent
 * back to the counting screen, which is all it is meant to use.
 */
class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isAdmin()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, 'Accès réservé aux administrateurs.');
        }

        return redirect()->route('regie.index')->with('error', 'Accès réservé aux administrateurs : ce compte sert uniquement à la régie.');
    }
}
