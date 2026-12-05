<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The React app sends the visitor's chosen language (Accept-Language: ar | en),
 * so error messages from the API come back in that language. Anything else → English.
 */
class SetLocaleFromRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        $wanted = strtolower(substr((string) $request->header('Accept-Language', 'en'), 0, 2));
        app()->setLocale($wanted === 'ar' ? 'ar' : 'en');

        return $next($request);
    }
}
