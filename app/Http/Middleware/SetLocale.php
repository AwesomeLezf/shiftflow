<?php

namespace App\Http\Middleware;

use App\Enums\Locale;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public const COOKIE = 'shiftflow_locale';

    public function handle(Request $request, Closure $next): Response
    {
        $cookie = $request->cookie(self::COOKIE);
        $guestLocale = is_string($cookie) ? Locale::tryFrom($cookie) : null;
        $locale = $request->user()?->locale ?? $guestLocale ?? Locale::English;

        App::setLocale($locale->value);

        return $next($request);
    }
}
