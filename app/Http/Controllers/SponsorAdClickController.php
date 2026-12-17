<?php

namespace App\Http\Controllers;

use App\Models\SponsorAd;
use App\Support\SponsorAds;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Counts a click on a sponsor card, then sends the visitor to the advertiser. */
class SponsorAdClickController extends Controller
{
    public function __invoke(Request $request, SponsorAd $ad, SponsorAds $ads): RedirectResponse
    {
        abort_unless(preg_match('#^https?://#i', $ad->link_url), 404);
        $ads->count($request, $ad, 'clicks');

        // A pitch is contacted on WhatsApp; the owner should see where the message comes from.
        $url = $ad->format === 'pitch' && str_starts_with($ad->link_url, 'https://wa.me/')
            ? $ad->link_url.'?text='.rawurlencode(__('Përshëndetje, e pashë :pitch në Gjej portier. A është e lirë për një ndeshje?', ['pitch' => $ad->advertiser]))
            : SponsorAds::withUtm($ad->link_url, (string) $request->query('slot'));

        return redirect()->away($url);
    }
}
