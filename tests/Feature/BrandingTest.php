<?php

namespace Tests\Feature;

use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BrandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_have_link_preview_tags_and_app_icons(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('<meta property="og:type" content="website">', false)
            ->assertSee('<meta property="og:image" content="'.url('/brand/og-image.png').'">', false)
            ->assertSee('<link rel="apple-touch-icon" href="/apple-touch-icon.png">', false)
            ->assertSee('<link rel="manifest" href="/manifest.webmanifest">', false);
    }

    public function test_a_lang_link_shows_the_preview_and_the_page_in_that_language(): void
    {
        $this->get('/?lang=en')
            ->assertSee('<html lang="en">', false)
            ->assertSee('<meta property="og:image" content="'.url('/brand/og-image-en.png').'">', false)
            ->assertSee('<meta property="og:url" content="'.url('/').'?lang=en">', false)
            ->assertSee('<link rel="canonical" href="'.url('/').'">', false)
            ->assertCookie(SetLocale::COOKIE, 'en');

        // German has a card but no page translation yet: the page opens in English and the choice is not remembered.
        $this->get('/browse?lang=de')
            ->assertSee('<html lang="en">', false)
            ->assertSee('<meta property="og:image" content="'.url('/brand/og-image-de.png').'">', false)
            ->assertSee('Finde einen Torwart', false)
            ->assertCookieMissing(SetLocale::COOKIE);

        // Unknown languages are ignored.
        $this->get('/?lang=xx')
            ->assertSee('<html lang="sq">', false)
            ->assertSee('<meta property="og:image" content="'.url('/brand/og-image.png').'">', false)
            ->assertSee('<meta property="og:url" content="'.url('/').'">', false);
    }

    public function test_brand_files_exist(): void
    {
        foreach ([
            'favicon.ico', 'apple-touch-icon.png', 'manifest.webmanifest',
            'brand/og-image.png', 'brand/og-image-en.png', 'brand/og-image-mk.png', 'brand/og-image-de.png', 'brand/icon-192.png', 'brand/icon-512.png',
            'brand/gjej-portier-logo-on-dark.svg', 'brand/gjej-portier-logo-on-light.svg',
            'brand/gjej-portier-app-icon.svg',
        ] as $file) {
            $this->assertGreaterThan(0, filesize(public_path($file)), $file);
        }
    }
}
