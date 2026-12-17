<?php

namespace App\Http\Controllers;

use App\Models\City;
use App\Models\Country;
use App\Support\AvailabilityCalendar;
use App\Support\GoalkeeperPricing;
use App\Support\GoalkeeperRankings;
use App\Support\SponsorAds;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Public leaderboards: a top 10 per country, the most active, the most booked and the goalkeeper of the month. */
class RankingsController extends Controller
{
    /** These always have a top 10 on the page; other countries join once one of their goalkeepers is ranked. */
    private const HOME_COUNTRIES = ['XK', 'AL', 'MK'];

    public function __invoke(Request $request, GoalkeeperRankings $rankings, SponsorAds $sponsors): Response
    {
        $filters = $request->validate([
            'category' => ['nullable', Rule::in(GoalkeeperRankings::CATEGORIES)],
            'period' => ['nullable', Rule::in(['all', 'month'])],
            'country_id' => ['nullable', 'integer', Rule::exists('countries', 'id')],
            'city_id' => ['nullable', 'integer', Rule::exists('cities', 'id')],
        ]);
        $category = $filters['category'] ?? 'top';
        $period = $category === 'month' ? 'month' : ($filters['period'] ?? 'all');
        $cityId = isset($filters['city_id']) ? (int) $filters['city_id'] : null;
        // A city always belongs to its own country, whatever the link says.
        $countryId = $cityId ? (int) City::whereKey($cityId)->value('country_id') : (isset($filters['country_id']) ? (int) $filters['country_id'] : null);
        $today = AvailabilityCalendar::today();
        $rows = $rankings->ranked($category, $period === 'month' ? $today : null, $countryId, $cityId);

        if ($category === 'top' && ! $countryId) {
            $byCountry = $rows->groupBy('countryId');
            $groups = Country::orderByRaw(GoalkeeperPricing::COUNTRY_ORDER)->orderBy('name')->get()
                ->filter(fn (Country $country) => in_array($country->code, self::HOME_COUNTRIES, true) || $byCountry->has($country->id))
                ->map(fn (Country $country) => ['country' => $country->name, 'keepers' => GoalkeeperRankings::top($byCountry->get($country->id, collect()))])->values()->all();
        } else {
            $groups = [['country' => null, 'keepers' => GoalkeeperRankings::top($rows)]];
        }
        $title = __('Top portierët').' | Gjej portier';
        $description = __('Portierët më aktivë dhe më të rezervuar në Gjej portier, sipas shtetit dhe qytetit.');

        return Inertia::render('Rankings', [
            'groups' => $groups,
            'sponsor' => $sponsors->pick('rankings', $countryId, $cityId),
            'previousWinner' => $category === 'month'
                ? GoalkeeperRankings::top($rankings->ranked('month', $today->startOfMonth()->subMonth(), $countryId, $cityId))[0] ?? null : null,
            'rules' => GoalkeeperRankings::rules(),
            'cities' => GoalkeeperPricing::cities(), 'countries' => GoalkeeperPricing::countries(),
            'filters' => ['category' => $category, 'period' => $period, 'country_id' => (string) ($countryId ?? ''), 'city_id' => (string) ($cityId ?? '')],
            'shareTitle' => $title, 'shareDescription' => $description,
        ])->withViewData(['shareTitle' => $title, 'shareDescription' => $description]);
    }
}
