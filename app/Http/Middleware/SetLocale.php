<?php

namespace App\Http\Middleware;

use App\Support\Locales;
use App\Support\SharePreview;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public const COOKIE = 'rezervogk_locale';

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->cookie(self::COOKIE);
        // Recovery links carry a whitelisted language, never a user-supplied origin.
        $linkLocale = $request->isMethod('GET') && $request->routeIs('password.reset') ? $request->query('locale') : null;
        // Shared links can choose the language too (?lang=en). German only has a link card, so the page opens in English.
        $shareLanguage = SharePreview::language($request);
        if (! Locales::supports($linkLocale) && $shareLanguage !== null) {
            $linkLocale = Locales::supports($shareLanguage) ? $shareLanguage : null;
            if ($shareLanguage === 'de' && ! Locales::supports($locale)) {
                $locale = 'en';
            }
        }
        if (Locales::supports($linkLocale)) {
            $locale = $linkLocale;
        }
        app()->setLocale(Locales::supports($locale) ? $locale : Locales::fromBrowser($request->getLanguages()));
        $response = $next($request);
        $response->setVary(['Cookie', 'Accept-Language'], false);
        if (Locales::supports($linkLocale)) {
            $response->headers->setCookie(cookie(self::COOKIE, $linkLocale, 525600, '/', null, $request->isSecure(), true, false, 'lax'));
        }

        return $response;
    }
}
