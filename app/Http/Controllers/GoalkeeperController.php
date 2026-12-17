<?php

namespace App\Http\Controllers;

use App\Http\Resources\GoalkeeperProfileResource;
use App\Models\City;
use App\Models\Country;
use App\Models\GoalkeeperProfile;
use App\Models\MatchFormat;
use App\Support\AvailabilityCalendar;
use App\Support\GoalkeeperCard;
use App\Support\GoalkeeperMatches;
use App\Support\GoalkeeperPricing;
use App\Support\ProfileAnalytics;
use App\Support\ProfilePhoto;
use App\Support\SearchDemand;
use App\Support\SponsorAds;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class GoalkeeperController extends Controller
{
    public const PER_PAGE = 8;

    public function index(Request $request, SearchDemand $demand, SponsorAds $sponsors): Response
    {
        $filters = $request->validate([
            'city_id' => ['nullable', 'integer', Rule::exists('cities', 'id')],
            'country_id' => ['nullable', 'integer', Rule::exists('countries', 'id')],
            'currency' => ['nullable', 'string', Rule::in(GoalkeeperPricing::CURRENCIES)],
            'max_price' => ['nullable', 'numeric', 'min:0', 'max:1000000', 'regex:/^\d+(\.\d{1,2})?$/'],
            'format' => ['nullable', 'string', Rule::exists('match_formats', 'code')],
            'date' => ['nullable', ...array_slice(AvailabilityCalendar::dateRules(), 1)],
            'verified' => ['nullable', Rule::in(['1'])],
        ]);
        $country = isset($filters['country_id']) ? Country::find($filters['country_id'])?->code
            : (isset($filters['city_id']) ? City::with('country')->find($filters['city_id'])?->country?->code : null);
        // With no country, city or currency chosen the list shows every currency (each card shows its own price),
        // so profiles priced in ALL or MKD are not hidden. Prices can only be compared, and so filtered, within one
        // currency: a country or city picks its default currency, and a bare max_price keeps meaning EUR.
        $currency = $filters['currency'] ?? ($country || isset($filters['max_price']) ? GoalkeeperPricing::defaultCurrency($country) : null);
        if ($country && ! in_array($currency, GoalkeeperPricing::allowed($country), true)) {
            throw ValidationException::withMessages(['currency' => __('Kjo monedhë nuk lejohet për vendin e zgjedhur.')]);
        }
        $priceLimits = GoalkeeperPricing::filterLimits();
        $maxPrice = $currency ? ($filters['max_price'] ?? $priceLimits[$currency]) : null;
        $query = GoalkeeperProfile::publiclyVisible()->with(['city.country', 'additionalCities', 'contact', 'matchFormats', 'upcomingAvailabilities', 'upcomingAvailabilityExceptions', 'upcomingBookedMatches.city', 'weeklyHours']);
        if ($currency) {
            $query->where('currency', $currency)->where('price_cents', '<=', GoalkeeperPricing::minorUnits((string) $maxPrice));
        }

        if ($cityId = $filters['city_id'] ?? null) {
            $query->servingCity((int) $cityId);
        }
        if ($countryId = $filters['country_id'] ?? null) {
            $query->whereHas('city', fn ($city) => $city->where('country_id', $countryId));
        }
        if ($format = $filters['format'] ?? null) {
            $query->whereHas('matchFormats', fn ($formats) => $formats->where('code', $format));
        }

        $date = $filters['date'] ?? null;
        if ($verifiedOnly = ($filters['verified'] ?? null) === '1') {
            $query->whereNotNull('verified_at');
        }

        $page = $query->orderByDesc('is_featured')->orderBy('id')->paginate(self::PER_PAGE)->withQueryString();
        $demandCity = isset($cityId) && $cityId ? (int) $cityId : null;
        $demandCountry = isset($countryId) && $countryId ? (int) $countryId : ($demandCity ? City::whereKey($demandCity)->value('country_id') : null);
        $demand->record($request, $demandCountry, $demandCity, $format ?? null, $page->total());

        $sponsorCity = isset($cityId) && $cityId ? (int) $cityId : null;
        $sponsorCountry = isset($countryId) && $countryId ? (int) $countryId : ($sponsorCity ? City::whereKey($sponsorCity)->value('country_id') : null);

        return Inertia::render('Browse', [
            'sponsors' => $sponsors->pickMany('browse', $sponsorCountry, $sponsorCity),
            'pitches' => $sponsors->pitches($sponsorCity),
            'keepers' => GoalkeeperProfileResource::collection($page->getCollection())->resolve(),
            'pagination' => [
                'page' => $page->currentPage(), 'lastPage' => $page->lastPage(),
                'total' => $page->total(), 'perPage' => $page->perPage(),
            ],
            'cities' => GoalkeeperPricing::cities(),
            'countries' => GoalkeeperPricing::countries(),
            'formats' => MatchFormat::inPreferredOrder()->pluck('code'),
            'priceLimits' => $priceLimits,
            'today' => AvailabilityCalendar::today()->toDateString(),
            'maxDate' => AvailabilityCalendar::maxDate()->toDateString(),
            'filters' => [
                'city_id' => isset($cityId) ? (string) $cityId : '',
                'country_id' => isset($countryId) ? (string) $countryId : '',
                'max_price' => $currency ? (float) $maxPrice : null, 'currency' => $currency ?? '',
                'format' => $format ?? '',
                'date' => $date ?? '',
                'verified' => $verifiedOnly ? '1' : '',
            ],
        ]);
    }

    public function showBySlug(Request $request, string $slug, ProfileAnalytics $analytics): Response
    {
        return $this->show($request, GoalkeeperProfile::where('slug', $slug)->firstOrFail(), $analytics);
    }

    public function show(Request $request, GoalkeeperProfile $keeper, ProfileAnalytics $analytics): Response
    {
        abort_unless(GoalkeeperProfile::publiclyVisible()->whereKey($keeper->id)->exists(), 404);
        $data = $request->validate(['date' => ['nullable', ...array_slice(AvailabilityCalendar::dateRules(), 1)]]);
        $analytics->record($request, $keeper, 'view');
        $keeper->load(['city.country', 'additionalCities', 'contact', 'matchFormats', 'upcomingAvailabilities', 'upcomingAvailabilityExceptions', 'upcomingBookedMatches.city', 'weeklyHours']);

        $appUrl = rtrim(config('app.url'), '/');
        $profileUrl = $appUrl.$keeper->publicPath();
        $photoUrl = ProfilePhoto::url($keeper->photo_path, $keeper->photo_url);
        $description = trim($keeper->bio) !== ''
            ? Str::limit(trim($keeper->bio), 220)
            : __('Portier :name nga :city. Shiko profilin dhe kontakto drejtpërdrejt.', ['name' => $keeper->name, 'city' => $keeper->serviceCities()->pluck('name')->join(', ').', '.$keeper->city->country->name]);

        $title = $keeper->name.' | Gjej portier';

        return Inertia::render('Profile', [
            'keeper' => (new GoalkeeperProfileResource($keeper))->resolve(),
            'matches' => app(GoalkeeperMatches::class)->publicSummary($keeper),
            'card' => app(GoalkeeperCard::class)->for($keeper),
            'sponsor' => app(SponsorAds::class)->pick('profile', $keeper->city?->country_id, $keeper->city_id),
            'shareTitle' => $title,
            'shareUrl' => $profileUrl,
            'shareDescription' => $description,
            'shareImage' => Str::startsWith($photoUrl, ['http://', 'https://']) ? $photoUrl : $appUrl.'/'.ltrim($photoUrl, '/'),
            'calendar' => AvailabilityCalendar::week($keeper, $data['date'] ?? null),
            'today' => AvailabilityCalendar::today()->toDateString(),
            'maxDate' => AvailabilityCalendar::maxDate()->toDateString(),
            'selectedDate' => $data['date'] ?? AvailabilityCalendar::today()->toDateString(),
        ])->withViewData([
            'shareTitle' => $title,
            'shareDescription' => $description,
            'shareUrl' => $profileUrl,
            'shareImage' => Str::startsWith($photoUrl, ['http://', 'https://']) ? $photoUrl : $appUrl.'/'.ltrim($photoUrl, '/'),
        ]);
    }
}
