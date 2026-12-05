<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Customer-only routes (cart, checkout, my bookings, profile).
 * The server decides access, never the browser.
 */
class EnsureUserIsCustomer
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isCustomer() || ! $user->is_active) {
            return response()->json(['message' => 'This area is for customer accounts.'], 403);
        }

        return $next($request);
    }
}
