<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateGoalkeeperRequest;
use App\Http\Resources\GoalkeeperProfileResource;
use App\Models\GoalkeeperProfile;
use App\Models\MatchFormat;
use App\Support\AvailabilityCalendar;
use App\Support\BankTransfer;
use App\Support\GoalkeeperCard;
use App\Support\GoalkeeperEligibility;
use App\Support\GoalkeeperMatches;
use App\Support\GoalkeeperPricing;
use App\Support\GoalkeeperTrial;
use App\Support\LaunchModel;
use App\Support\PaymentView;
use App\Support\ProfileAnalytics;
use App\Support\ProfilePhoto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class DashboardController extends Controller
{
    public function show(Request $request, ProfileAnalytics $analytics, GoalkeeperMatches $matches, GoalkeeperCard $card): Response|RedirectResponse
    {
        $profile = $request->user()->goalkeeperProfile;
        if (! $profile && $request->user()->is_admin) {
            // Admin-only accounts have no goalkeeper dashboard; send them to the admin panel.
            return redirect()->route('admin.dashboard');
        }
        abort_unless($profile, 403);
        Gate::authorize('update', $profile);
        $profile->load(['city.country', 'additionalCities', 'contact', 'matchFormats', 'upcomingAvailabilities', 'upcomingAvailabilityExceptions', 'upcomingBookedMatches.city', 'weeklyHours']);

        return Inertia::render('Dashboard', [
            'keeper' => (new GoalkeeperProfileResource($profile))->resolve(),
            'verificationRequest' => $profile->verificationRequest ? [
                'status' => $profile->verificationRequest->status,
                'submittedAt' => $profile->verificationRequest->submitted_at->toIso8601String(),
                'reviewedAt' => $profile->verificationRequest->reviewed_at?->toIso8601String(),
                'reviewNote' => $profile->verificationRequest->review_note,
            ] : null,
            'analytics' => $analytics->dashboard($profile),
            'matches' => $matches->dashboard($profile),
            'card' => $card->for($profile), 'cardRules' => GoalkeeperCard::rules(),
            'cities' => GoalkeeperPricing::cities(),
            'cityId' => $profile->city_id,
            'extraCityIds' => $profile->additionalCities->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            'accountEmail' => $request->user()->email,
            // The site owner/admin account cannot delete itself (the server also refuses).
            'canDeleteAccount' => ! $request->user()->is_admin && ! $request->user()->hasSuperAdminIdentity(),
            'access' => GoalkeeperEligibility::status($request->user()),
            ...(LaunchModel::isFree() ? [] : [
                'trial' => GoalkeeperTrial::status($request->user()),
                'bankTransfer' => ['configured' => BankTransfer::configured(), 'bank' => BankTransfer::details()],
                'payments' => $request->user()->manualPayments()->with('subscription')->latest('id')->limit(20)->get()->map(fn ($payment) => PaymentView::owner($payment)),
            ]),
            'formats' => MatchFormat::inPreferredOrder()->pluck('code'),
            'availabilityWindow' => AvailabilityCalendar::window($profile),
            'extraDates' => $profile->upcomingAvailabilities
                ->filter(fn ($row) => $row->available_on->toDateString() <= AvailabilityCalendar::maxDate()->toDateString())
                ->map(fn ($row) => $row->available_on->toDateString())->values()->all(),
            'extraDateCities' => (object) $profile->upcomingAvailabilities
                ->filter(fn ($row) => $row->available_on->toDateString() <= AvailabilityCalendar::maxDate()->toDateString())
                ->mapWithKeys(fn ($row) => [$row->available_on->toDateString() => $row->offeredCityIds($profile->serviceCityIds())])->all(),
            'offDates' => $profile->upcomingAvailabilityExceptions
                ->filter(fn ($row) => $row->unavailable_on->toDateString() <= AvailabilityCalendar::maxDate()->toDateString())
                ->map(fn ($row) => $row->unavailable_on->toDateString())->values()->all(),
            'today' => AvailabilityCalendar::today()->toDateString(),
            'maxDate' => AvailabilityCalendar::maxDate()->toDateString(),
        ]);
    }

    public function update(UpdateGoalkeeperRequest $request, GoalkeeperProfile $keeper, ProfilePhoto $photos): RedirectResponse
    {
        $data = $request->validated();
        $path = $request->hasFile('photo') ? $photos->store($request->file('photo')) : null;
        $removePhoto = $request->boolean('remove_photo');
        try {
            $oldPath = DB::transaction(function () use ($data, $keeper, $request, $path, $removePhoto) {
                $profile = GoalkeeperProfile::whereKey($keeper->id)->lockForUpdate()->firstOrFail();
                Gate::authorize('update', $profile);
                $oldPath = $profile->photo_path;
                $profile->fill([
                    'name' => $data['name'], 'city_id' => $data['city_id'], 'bio' => $data['bio'],
                    'price_cents' => GoalkeeperPricing::minorUnits((string) $data['price']), 'currency' => $data['currency'],
                    'experience_years' => $data['experience_years'] ?? $profile->experience_years,
                    'languages' => $data['languages'] ?? $profile->languages,
                ]);
                // Optional details: only touched when the form sends them, so older forms keep them as they are.
                foreach (['level', 'current_club', 'preferred_foot', 'height_cm'] as $field) {
                    if (array_key_exists($field, $data)) {
                        $profile->{$field} = $data[$field];
                    }
                }
                if (array_key_exists('play_types', $data)) {
                    $profile->play_types = array_values($data['play_types'] ?? []) ?: null;
                }
                if ($path || $removePhoto) {
                    $profile->photo_path = $path;
                    $profile->photo_url = $path ? Storage::disk('public')->url($path) : '/keeper-placeholder.svg';
                }
                $profile->save();
                $profile->load('city');
                $extraCityIds = array_key_exists('extra_city_ids', $data)
                    ? ($data['extra_city_ids'] ?? [])
                    : $profile->additionalCities()->where('cities.country_id', $profile->city->country_id)->pluck('cities.id')->all();
                $profile->syncAdditionalCities($extraCityIds);
                $existingContact = $profile->contact;
                $profile->contact()->updateOrCreate([], [
                    'phone' => $data['phone'],
                    'whatsapp' => isset($data['whatsapp']) ? ltrim($data['whatsapp'], '+') : ($existingContact?->whatsapp ?? ltrim($data['phone'], '+')),
                ]);
                if (isset($data['formats'])) {
                    $profile->matchFormats()->sync(MatchFormat::whereIn('code', $data['formats'])->pluck('id'));
                }
                $request->user()->update(['name' => $data['name']]);

                return $oldPath;
            });
        } catch (Throwable $exception) {
            $photos->delete($path);
            throw $exception;
        }
        if ($path || $removePhoto) {
            $photos->delete($oldPath);
        }

        return to_route('dashboard')->with('status', __('Ndryshimet u ruajtën.'));
    }
}
