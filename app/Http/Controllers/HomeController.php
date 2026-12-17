<?php

namespace App\Http\Controllers;

use App\Http\Resources\GoalkeeperProfileResource;
use App\Models\GoalkeeperProfile;
use App\Support\AvailabilityCalendar;
use App\Support\GoalkeeperPricing;
use App\Support\SponsorAds;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(SponsorAds $sponsors): Response
    {
        return Inertia::render('Home', [
            'sponsor' => $sponsors->pick('home'),
            'deals' => $sponsors->deals(limit: 5),
            'keepers' => GoalkeeperProfileResource::collection(GoalkeeperProfile::publiclyVisible()->with(['city.country', 'additionalCities', 'contact', 'matchFormats', 'upcomingAvailabilities', 'upcomingAvailabilityExceptions', 'upcomingBookedMatches.city', 'weeklyHours'])
                ->orderByDesc('is_featured')->latest('id')->limit(4)->get())->resolve(),
            'cities' => GoalkeeperPricing::cities(),
            'countries' => GoalkeeperPricing::countries(),
            'today' => AvailabilityCalendar::today()->toDateString(),
            'initialDate' => '', // "Çdo datë": show every goalkeeper first
            'maxDate' => AvailabilityCalendar::maxDate()->toDateString(),
        ]);
    }
}
