<?php

namespace App\Http\Controllers;

use App\Support\SponsorAds;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Every running offer from the businesses that advertise, like the deals list on the home page but complete. */
class DealsController extends Controller
{
    public function __invoke(Request $request, SponsorAds $sponsors): Response
    {
        $countries = $sponsors->dealCountries();
        $country = collect($countries)->firstWhere('id', $request->integer('country'))['id'] ?? null;

        return Inertia::render('Deals', [
            'deals' => $sponsors->deals($country)['items'],
            'countries' => $countries,
            'country' => $country,
        ]);
    }
}
