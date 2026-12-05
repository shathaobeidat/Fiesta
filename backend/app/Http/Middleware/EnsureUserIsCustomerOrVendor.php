<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The shared session endpoint (GET /api/auth/me): active customers and approved providers. */
class EnsureUserIsCustomerOrVendor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $allowed = $user && $user->is_active
            && ($user->isCustomer() || ($user->isVendor() && $user->vendor_approval_status === 'approved'));

        if (! $allowed) {
            return response()->json(['message' => 'This area is for customer and provider accounts.'], 403);
        }

        return $next($request);
    }
}
