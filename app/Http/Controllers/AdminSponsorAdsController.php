<?php

namespace App\Http\Controllers;

use App\Models\City;
use App\Models\Country;
use App\Models\SponsorAd;
use App\Models\SponsorEnquiry;
use App\Support\AvailabilityCalendar;
use App\Support\PhoneNumber;
use App\Support\SponsorAds;
use App\Support\SponsorLogo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Admin: sponsor cards sold directly to local businesses, with their dates, targeting and view/click totals. */
class AdminSponsorAdsController extends Controller
{
    public function index(): Response
    {
        $today = AvailabilityCalendar::today();
        $since = $today->subDays(29)->toDateString();
        $totals = DB::table('sponsor_ad_stats')->select('sponsor_ad_id')
            ->selectRaw('SUM(impressions) as impressions, SUM(clicks) as clicks')
            ->selectRaw('SUM(CASE WHEN stat_date >= ? THEN impressions ELSE 0 END) as impressions_30', [$since])
            ->selectRaw('SUM(CASE WHEN stat_date >= ? THEN clicks ELSE 0 END) as clicks_30', [$since])
            ->groupBy('sponsor_ad_id')->get()->keyBy('sponsor_ad_id');

        $slots = DB::table('sponsor_ad_stats')->select('sponsor_ad_id', 'slot')->where('stat_date', '>=', $since)
            ->selectRaw('SUM(impressions) as impressions, SUM(clicks) as clicks')
            ->groupBy('sponsor_ad_id', 'slot')->orderByDesc('impressions')->get()->groupBy('sponsor_ad_id');

        return Inertia::render('AdminSponsors', [
            'ads' => SponsorAd::query()->with(['country:id,name', 'city:id,name'])->latest('id')->get()->map(function (SponsorAd $ad) use ($totals, $slots, $today) {
                $row = $totals[$ad->id] ?? null;
                $running = $ad->is_active && $ad->starts_on->toDateString() <= $today->toDateString()
                    && (! $ad->ends_on || $ad->ends_on->toDateString() >= $today->toDateString());

                return [
                    'id' => $ad->id, 'advertiser' => $ad->advertiser, 'headline' => $ad->headline, 'body' => $ad->body,
                    'cta' => $ad->cta, 'linkUrl' => $ad->link_url, 'logo' => SponsorAds::logoUrl($ad->logo_path),
                    'image' => SponsorAds::logoUrl($ad->image_path), 'accent' => $ad->accent_color, 'badge' => $ad->badge,
                    'format' => $ad->format, 'priceText' => $ad->price_text, 'area' => $ad->area,
                    'whatsapp' => $ad->format === 'pitch' ? '+'.basename($ad->link_url) : null,
                    'slots' => ($slots[$ad->id] ?? collect())->map(fn ($row) => ['slot' => $row->slot, 'impressions' => (int) $row->impressions, 'clicks' => (int) $row->clicks])->values(),
                    'placement' => $ad->placement, 'countryId' => $ad->country_id, 'cityId' => $ad->city_id,
                    'country' => $ad->country?->name, 'city' => $ad->city?->name,
                    'startsOn' => $ad->starts_on->toDateString(), 'endsOn' => $ad->ends_on?->toDateString(),
                    'isActive' => $ad->is_active, 'isRunning' => $running, 'adminNote' => $ad->admin_note,
                    'impressions' => (int) ($row->impressions ?? 0), 'clicks' => (int) ($row->clicks ?? 0),
                    'impressions30' => (int) ($row->impressions_30 ?? 0), 'clicks30' => (int) ($row->clicks_30 ?? 0),
                ];
            }),
            'enquiries' => SponsorEnquiry::query()->orderByRaw('handled_at IS NOT NULL')->latest('id')->limit(100)->get()->map(fn (SponsorEnquiry $item) => [
                'id' => $item->id, 'business' => $item->business, 'contact' => $item->contact, 'city' => $item->city, 'placement' => $item->placement,
                'offer' => $item->offer, 'message' => $item->message, 'handled' => $item->handled_at !== null, 'createdAt' => $item->created_at->toIso8601String(),
            ]),
            'countries' => Country::query()->orderBy('name')->get(['id', 'name']),
            'cities' => City::query()->orderBy('name')->get(['id', 'name', 'country_id']),
            'today' => $today->toDateString(),
        ]);
    }

    public function store(Request $request, SponsorLogo $logos): RedirectResponse
    {
        $data = $this->validated($request);
        $data['logo_path'] = $request->hasFile('logo') ? $logos->store($request->file('logo')) : null;
        $data['image_path'] = $request->hasFile('image') ? $logos->storeCover($request->file('image')) : null;
        SponsorAd::create($data);

        return back()->with('status', __('Reklama u shtua.'));
    }

    public function update(Request $request, SponsorAd $ad, SponsorLogo $logos): RedirectResponse
    {
        $data = $this->validated($request);
        if ($request->hasFile('logo') || $request->boolean('remove_logo')) {
            $logos->delete($ad->logo_path);
            $data['logo_path'] = $request->hasFile('logo') ? $logos->store($request->file('logo')) : null;
        }
        if ($request->hasFile('image') || $request->boolean('remove_image')) {
            $logos->delete($ad->image_path);
            $data['image_path'] = $request->hasFile('image') ? $logos->storeCover($request->file('image')) : null;
        }
        $ad->update($data);

        return back()->with('status', __('Reklama u përditësua.'));
    }

    public function toggle(SponsorAd $ad): RedirectResponse
    {
        $ad->update(['is_active' => ! $ad->is_active]);

        return back()->with('status', $ad->is_active ? __('Reklama u aktivizua.') : __('Reklama u ndal.'));
    }

    public function destroy(SponsorAd $ad, SponsorLogo $logos): RedirectResponse
    {
        $logos->delete($ad->logo_path);
        $logos->delete($ad->image_path);
        $ad->delete();

        return back()->with('status', __('Reklama u fshi.'));
    }

    public function handleEnquiry(SponsorEnquiry $enquiry): RedirectResponse
    {
        $enquiry->update(['handled_at' => $enquiry->handled_at ? null : now()]);

        return back();
    }

    public function destroyEnquiry(SponsorEnquiry $enquiry): RedirectResponse
    {
        $enquiry->delete();

        return back()->with('status', __('Kërkesa u fshi.'));
    }

    private function validated(Request $request): array
    {
        $pitch = $request->input('format') === 'pitch';
        if ($pitch && is_string($request->input('whatsapp'))) {
            $country = is_scalar($request->input('country_id')) ? Country::whereKey($request->input('country_id'))->value('code') : null;
            $request->merge(['whatsapp' => PhoneNumber::international($request->input('whatsapp'), PhoneNumber::DIAL_CODES[$country] ?? null)]);
        }
        $data = $request->validate([
            'format' => ['sometimes', Rule::in(SponsorAd::FORMATS)],
            'price_text' => ['nullable', 'string', 'max:40'],
            'area' => ['nullable', 'string', 'max:80'],
            'whatsapp' => [Rule::requiredIf($pitch), 'nullable', 'string', 'regex:'.PhoneNumber::PATTERN],
            'advertiser' => ['required', 'string', 'max:100'],
            'headline' => [Rule::requiredIf(! $pitch), 'nullable', 'string', 'max:80'],
            'body' => ['nullable', 'string', 'max:160'],
            'cta' => ['nullable', 'string', 'max:30'],
            'link_url' => [Rule::excludeIf($pitch), 'required', 'string', 'max:500', 'url:http,https'],
            'placement' => [Rule::requiredIf(! $pitch), Rule::in(SponsorAd::PLACEMENTS)],
            'country_id' => [Rule::requiredIf($pitch), 'nullable', 'integer', Rule::exists('countries', 'id')],
            'city_id' => [Rule::requiredIf($pitch), 'nullable', 'integer', Rule::exists('cities', 'id')->where('country_id', $request->input('country_id') ?: -1)],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'is_active' => ['sometimes', 'boolean'],
            'admin_note' => ['nullable', 'string', 'max:500'],
            'logo' => SponsorLogo::rules(),
            'remove_logo' => ['sometimes', 'boolean'],
            'image' => SponsorLogo::rules(),
            'remove_image' => ['sometimes', 'boolean'],
            'accent_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'badge' => [Rule::requiredIf(! $pitch && $request->input('placement') === 'deals'), 'nullable', 'string', 'max:16'],
        ], [
            'badge.required' => __('Lista e ofertave ka nevojë për zbritjen, p.sh. -15%.'),
            'city_id.exists' => __('Zgjidh një qytet nga shteti i zgjedhur.'),
            'whatsapp.regex' => PhoneNumber::error($country ?? null),
        ]);
        unset($data['logo'], $data['remove_logo'], $data['image'], $data['remove_image']);
        // The same columns serve both formats; whatever does not belong to the chosen one is cleared.
        $data = $pitch
            ? [...$data, 'headline' => Str::limit($data['advertiser'], 80, ''), 'link_url' => 'https://wa.me/'.ltrim($data['whatsapp'], '+'), 'placement' => 'browse', 'cta' => null, 'badge' => null]
            : [...$data, 'format' => 'ad', 'price_text' => null, 'area' => null];
        unset($data['whatsapp']);
        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }
}
