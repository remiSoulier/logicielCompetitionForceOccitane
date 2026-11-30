<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Administration is reserved to organiser accounts (every account is one;
 * the régie and the referees use access codes, without an account).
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

        return redirect()->route('login');
    }
}
