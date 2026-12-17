<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    /**
     * Set the application locale from the X-Locale request header.
     * Mirrors the reference project's language switch (sess_language_id)
     * but scoped per-request instead of per-session.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->header('X-Locale', config('app.locale'));

        if (!in_array($locale, ['en', 'ga'], true)) {
            $locale = config('app.locale');
        }

        app()->setLocale($locale);

        return $next($request);
    }
}
