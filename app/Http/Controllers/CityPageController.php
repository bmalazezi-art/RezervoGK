<?php

namespace App\Http\Controllers;

use App\Http\Resources\GoalkeeperProfileResource;
use App\Models\City;
use App\Models\GoalkeeperProfile;
use App\Support\GoalkeeperPricing;
use App\Support\SponsorAds;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Portierë në Prishtinë": one page per open city, so people who search for a goalkeeper
 * in their city on Google land on a page about exactly that city.
 */
class CityPageController extends Controller
{
    public const MAX_KEEPERS = 24;

    public function index(): Response
    {
        $counts = $this->keeperCounts();
        $countries = $this->cities()->groupBy(fn (City $city) => $city->country->name)
            ->map(fn (Collection $cities, string $country) => [
                'country' => $country,
                'region' => GoalkeeperPricing::region($cities->first()->country->code),
                'cities' => $cities->map(fn (City $city) => $this->cityData($city) + ['keepers' => $counts[$city->id] ?? 0])->values()->all(),
            ])->values()->all();
        $title = __('Portierë sipas qytetit').' | Gjej portier';
        $description = __('Gjej portier në qytetin tënd: Kosovë, Shqipëri, Maqedoni e Veriut, Mal i Zi, Gjermani, Austri, Francë, Holandë, SHBA, Kanada dhe Australi. Kontakto direkt në WhatsApp, falas.');

        return Inertia::render('CityIndex', ['countries' => $countries, 'shareTitle' => $title, 'shareDescription' => $description])
            ->withViewData(['shareTitle' => $title, 'shareDescription' => $description]);
    }

    public function show(string $slug, SponsorAds $sponsors): Response
    {
        $city = $this->cities()->first(fn (City $city) => self::slug($city) === $slug);
        abort_unless($city, 404);
        $query = GoalkeeperProfile::publiclyVisible()->servingCity($city->id);
        $total = (clone $query)->count();
        $keepers = $query->with(['city.country', 'additionalCities', 'contact', 'matchFormats', 'upcomingAvailabilities', 'upcomingAvailabilityExceptions', 'upcomingBookedMatches.city', 'weeklyHours'])
            ->orderByDesc('is_featured')->orderByRaw('verified_at IS NULL')->orderBy('id')->limit(self::MAX_KEEPERS)->get();
        $nearby = $this->cities()->where('country_id', $city->country_id)->reject(fn (City $other) => $other->is($city))
            ->map(fn (City $other) => $this->cityData($other))->values()->all();

        $place = $city->name.', '.$city->country->name;
        $title = __('Portierë në :city', ['city' => $place]).' | Gjej portier';
        $description = $total > 0
            ? __(':count portierë në :city. Gjej portier për ndeshjen tënde dhe kontakto direkt në WhatsApp, falas.', ['count' => $total, 'city' => $place])
            : __('Gjej portier për ndeshjen tënde në :city. Kontakto direkt në WhatsApp, falas. Je portier? Krijo profilin falas.', ['city' => $place]);
        $url = rtrim(config('app.url'), '/').'/portiere/'.$slug;

        return Inertia::render('CityPage', [
            'city' => $this->cityData($city) + ['country' => $city->country->name, 'countryId' => $city->country_id],
            'keepers' => GoalkeeperProfileResource::collection($keepers)->resolve(),
            'total' => $total,
            'sponsor' => $sponsors->pick('browse', $city->country_id, $city->id),
            'pitches' => $sponsors->pitches($city->id),
            'nearby' => $nearby,
            'shareTitle' => $title, 'shareDescription' => $description,
        ])->withViewData(['shareTitle' => $title, 'shareDescription' => $description, 'shareUrl' => $url]);
    }

    /** Lists the home page, the search, the information pages, every city page and every public profile for search engines. */
    public function sitemap(): HttpResponse
    {
        $base = rtrim(config('app.url'), '/');
        $paths = ['/', '/browse', '/portiere', '/rankings', '/how-it-works', '/faq', '/contact', '/advertise'];
        foreach ($this->cities() as $city) {
            $paths[] = '/portiere/'.self::slug($city);
        }
        GoalkeeperProfile::publiclyVisible()->orderBy('id')->select(['goalkeeper_profiles.id', 'slug'])
            ->each(function (GoalkeeperProfile $profile) use (&$paths) {
                $paths[] = $profile->publicPath();
            });
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($paths as $path) {
            $xml .= '  <url><loc>'.e($base.$path).'</loc></url>'."\n";
        }

        return response($xml.'</urlset>'."\n", 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public static function slug(City $city): string
    {
        return Str::slug($city->name);
    }

    /** @return Collection<int, City> The open cities, the Balkans first. */
    private function cities(): Collection
    {
        $ids = array_column(GoalkeeperPricing::cities(), 'id');

        return City::with('country')->whereIn('id', $ids)->get()
            ->sortBy(fn (City $city) => [self::order($city->country->code), $city->country->name, $city->name])->values();
    }

    private static function order(string $code): int
    {
        return ['XK' => 1, 'AL' => 2, 'MK' => 3, 'ME' => 4][$code] ?? 5;
    }

    private function cityData(City $city): array
    {
        return ['id' => $city->id, 'name' => $city->name, 'slug' => self::slug($city)];
    }

    /** @return array<int, int> City id => number of public goalkeepers playing there (main or extra city). */
    private function keeperCounts(): array
    {
        $counts = [];
        GoalkeeperProfile::publiclyVisible()->with('additionalCities:id')->get(['goalkeeper_profiles.id', 'goalkeeper_profiles.city_id'])
            ->each(function (GoalkeeperProfile $profile) use (&$counts) {
                foreach (collect([$profile->city_id])->merge($profile->additionalCities->pluck('id'))->unique() as $id) {
                    $counts[$id] = ($counts[$id] ?? 0) + 1;
                }
            });

        return $counts;
    }
}
