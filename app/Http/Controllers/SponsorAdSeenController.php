<?php

namespace App\Http\Controllers;

use App\Models\SponsorAd;
use App\Support\AvailabilityCalendar;
use App\Support\SponsorAds;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The browser reports an ad once at least half of it has been on screen for a second, so advertisers only get real views. */
class SponsorAdSeenController extends Controller
{
    public function __invoke(Request $request, int $ad, SponsorAds $ads): Response
    {
        $running = SponsorAd::query()->runningOn(AvailabilityCalendar::today()->toDateString())->find($ad);
        if ($running) {
            $ads->count($request, $running, 'impressions');
        }

        return response()->noContent();
    }
}
