<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets the request through only for a signed-in, active admin account.
 * Used on every admin API route and every admin page route, so the
 * server decides access, never the browser.
 */
class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isAdmin() || ! $user->is_active) {
            // A disabled or non-admin session is ended rather than left half-open.
            if ($user) {
                Auth::guard('web')->logout();
                if ($request->hasSession()) {
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }
            }

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'You do not have access to the admin area.'], 403);
            }

            return redirect('/admin/login?denied=1');
        }

        return $next($request);
    }
}
