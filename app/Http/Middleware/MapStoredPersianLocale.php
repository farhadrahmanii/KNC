<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class MapStoredPersianLocale
{
    /**
     * Older sessions stored Persian as "per". PHP number formatting rejects that code.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasSession() && $request->session()->get('locale') === 'per') {
            $request->session()->put('locale', 'fa');
        }

        if ($request->cookie('filament_language_switch_locale') === 'per') {
            cookie()->queue(cookie()->forever('filament_language_switch_locale', 'fa'));
            $request->cookies->set('filament_language_switch_locale', 'fa');
        }

        return $next($request);
    }
}
