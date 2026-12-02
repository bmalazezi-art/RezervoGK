<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Link previews in a chosen language: a link with ?lang=en|sq|mk|de shows the Facebook/WhatsApp card in that
 * language, so the same page can be posted in an Albanian, an English and a German group. German has no
 * interface catalog yet; it only changes the card, and the page itself opens in English.
 */
final class SharePreview
{
    /** @var list<string> */
    public const LANGUAGES = ['sq', 'en', 'mk', 'de'];

    public static function language(Request $request): ?string
    {
        $language = $request->isMethod('GET') ? $request->query('lang') : null;

        return is_string($language) && in_array($language, self::LANGUAGES, true) ? $language : null;
    }

    /** Without a chosen language the card stays Albanian, as before. */
    public static function image(?string $language): string
    {
        return url('/brand/og-image'.($language && $language !== 'sq' ? '-'.$language : '').'.png');
    }

    /** The card text for languages the site has no catalog for; null means the normal translated text. */
    public static function description(?string $language): ?string
    {
        return $language === 'de'
            ? 'Finde einen Torwart für dein Spiel und kontaktiere ihn direkt per WhatsApp oder Telefon. Kostenlos.'
            : null;
    }

    /** Keeps ?lang on og:url: Facebook reads the card from og:url, and without it would fall back to the Albanian one. */
    public static function url(string $url, ?string $language): string
    {
        return $language ? $url.(str_contains($url, '?') ? '&' : '?').'lang='.$language : $url;
    }
}
