<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** bn by default; ?lang=en or the user's saved locale switches to English. */
class SetLocale
{
    public const LOCALES = ['bn', 'en'];

    public function handle(Request $request, Closure $next): Response
    {
        if (in_array($request->query('lang'), self::LOCALES, true)) {
            $request->session()->put('locale', $request->query('lang'));
        }

        $locale = $request->session()->get('locale') ?? $request->user()?->locale ?? config('app.locale');

        app()->setLocale(in_array($locale, self::LOCALES, true) ? $locale : 'bn');

        return $next($request);
    }
}
