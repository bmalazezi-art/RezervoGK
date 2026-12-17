<?php

namespace App\Support;

use App\Models\Country;
use App\Models\SponsorAd;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Picks the sponsor cards for a page and keeps daily totals of views and clicks. The choice depends only on the
 * placement and on the city/country being looked at, never on who the visitor is. A view is reported by the browser
 * once the ad has really been on screen. A visitor is counted at most once per ad and day (session flag), and robots,
 * link previews, prefetches and administrators are not counted.
 */
class SponsorAds
{
    private const BOTS = '/bot|crawl|spider|slurp|preview|facebookexternalhit|whatsapp|telegram|curl|wget|python|headless/i';

    public function pick(string $placement, ?int $countryId = null, ?int $cityId = null): ?array
    {
        return $this->pickMany($placement, $countryId, $cityId, 1)[0] ?? null;
    }

    /** Up to $limit ads for one page, never two from the same business. */
    public function pickMany(string $placement, ?int $countryId = null, ?int $cityId = null, int $limit = 2): array
    {
        return SponsorAd::query()->with(['city:id,name', 'country:id,name'])->runningOn(AvailabilityCalendar::today()->toDateString())
            // Pitches have their own list; a profile is the one page where they share the slot with other ads.
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('format', 'ad')->whereIn('placement', [$placement, 'all']))
                ->when($placement === 'profile', fn ($q) => $q->orWhere('format', 'pitch')))
            ->where(fn ($q) => $q->whereNull('country_id')->when($countryId, fn ($q) => $q->orWhere('country_id', $countryId)))
            ->where(fn ($q) => $q->whereNull('city_id')->when($cityId, fn ($q) => $q->orWhere('city_id', $cityId)))
            // The most specific match wins (this city, then this country, then everywhere); ties rotate.
            ->orderByRaw('city_id IS NULL')->orderByRaw('country_id IS NULL')->inRandomOrder()
            ->get()->unique('advertiser')->take($limit)->map(fn (SponsorAd $ad) => $this->data($ad, $placement))->values()->all();
    }

    /** The pitches of one city, in a new order every time so no owner is always last. */
    public function pitches(?int $cityId, int $limit = 3): array
    {
        return $cityId ? SponsorAd::query()->with(['city:id,name', 'country:id,name'])->runningOn(AvailabilityCalendar::today()->toDateString())
            ->where('format', 'pitch')->where('city_id', $cityId)->inRandomOrder()->limit($limit)->get()
            ->map(fn (SponsorAd $ad) => $this->data($ad, 'pitches'))->values()->all() : [];
    }

    /**
     * The offers list: ads booked for it that carry an offer tag ("-15%"), the ones ending soonest first, each with
     * the days it has left. Without a country every offer is listed; with one, that country's and the ones for everywhere.
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function deals(?int $countryId = null, ?int $limit = null): array
    {
        $today = AvailabilityCalendar::today()->toDateString();
        $query = $this->dealsQuery()->when($countryId, fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereNull('country_id')->orWhere('country_id', $countryId)));
        $total = (clone $query)->count();
        $items = $query->with(['city:id,name', 'country:id,name'])->orderByRaw('ends_on IS NULL')->orderBy('ends_on')->latest('id')
            ->when($limit, fn (Builder $q) => $q->limit($limit))->get()
            ->map(fn (SponsorAd $ad) => [...$this->data($ad, 'deals'), 'daysLeft' => $ad->ends_on
                ? (int) CarbonImmutable::parse($today, 'UTC')->diffInDays(CarbonImmutable::parse($ad->ends_on->toDateString(), 'UTC'))
                : null])->values()->all();

        return ['items' => $items, 'total' => $total];
    }

    /** The countries that have an offer of their own today, for the filter on the offers page. */
    public function dealCountries(): array
    {
        return Country::query()->whereIn('id', $this->dealsQuery()->whereNotNull('country_id')->select('country_id'))
            ->orderBy('name')->get(['id', 'name'])->map(fn (Country $country) => ['id' => $country->id, 'name' => $country->name])->all();
    }

    private function dealsQuery(): Builder
    {
        return SponsorAd::query()->runningOn(AvailabilityCalendar::today()->toDateString())
            ->where('format', 'ad')->where('placement', 'deals')->whereNotNull('badge')->where('badge', '!=', '');
    }

    private function data(SponsorAd $ad, string $slot): array
    {
        return [
            'id' => $ad->id, 'advertiser' => $ad->advertiser, 'headline' => $ad->headline, 'body' => $ad->body,
            'cta' => $ad->cta, 'logo' => self::logoUrl($ad->logo_path), 'image' => self::logoUrl($ad->image_path),
            'accent' => $ad->accent_color, 'badge' => $ad->badge, 'place' => $ad->city?->name ?? $ad->country?->name,
            'format' => $ad->format, 'price' => $ad->price_text, 'area' => $ad->area, 'slot' => $slot,
            'url' => route('sponsor-ads.go', ['ad' => $ad, 'slot' => $slot], false),
        ];
    }

    /** @param 'impressions'|'clicks' $column */
    public function count(Request $request, SponsorAd $ad, string $column): void
    {
        if (! $request->hasSession() || $request->isMethod('HEAD') || preg_match(self::BOTS, (string) $request->userAgent())
            || in_array('prefetch', [$request->header('Purpose'), $request->header('Sec-Purpose')], true)
            || $request->header('X-Inertia-Prefetch') === 'true'
            || ($request->user()?->can('review-reports') ?? false)) {
            return;
        }
        $day = AvailabilityCalendar::today()->toDateString();
        $key = "sponsor_ads.{$ad->id}.{$column}.{$day}";
        if ($request->session()->has($key)) {
            return;
        }
        $slot = in_array($request->query('slot'), SponsorAd::SLOTS, true) ? $request->query('slot') : '';
        DB::transaction(function () use ($ad, $day, $slot, $column) {
            $values = ['sponsor_ad_id' => $ad->id, 'stat_date' => $day, 'slot' => $slot];
            DB::table('sponsor_ad_stats')->insertOrIgnore([...$values, 'impressions' => 0, 'clicks' => 0, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('sponsor_ad_stats')->where($values)->increment($column);
        });
        $request->session()->put($key, true);
    }

    /**
     * Tags the advertiser's link so their own analytics show the visit as coming from Gjej Portier, and from which
     * placement. Only a source, a medium and a placement: nothing about the visitor. Links that already carry their own
     * utm_source, and WhatsApp links, are left as they are.
     */
    public static function withUtm(string $url, string $slot): string
    {
        $parts = parse_url($url);
        if (! $parts || ! isset($parts['host']) || str_contains($parts['host'], 'wa.me') || str_contains($parts['query'] ?? '', 'utm_source=')) {
            return $url;
        }
        [$base, $fragment] = array_pad(explode('#', $url, 2), 2, null);
        $tags = http_build_query(['utm_source' => 'gjejportier', 'utm_medium' => 'sponsored', 'utm_campaign' => in_array($slot, SponsorAd::SLOTS, true) ? $slot : 'site']);

        return $base.(str_contains($base, '?') ? '&' : '?').$tags.($fragment !== null ? '#'.$fragment : '');
    }

    public static function logoUrl(?string $path): ?string
    {
        return $path && preg_match('/^sponsor-(logos|images)\/[a-f0-9-]{36}\.(jpg|png)$/D', $path) ? Storage::disk('public')->url($path) : null;
    }
}
