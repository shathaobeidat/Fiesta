<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;


class EnsureUserIsVendor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isVendor() || ! $user->is_active || $user->vendor_approval_status !== 'approved') {
            return response()->json(['message' => 'This area is for approved provider accounts.'], 403);
        }

        return $next($request);
    }
}
