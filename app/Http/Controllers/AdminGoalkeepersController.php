<?php

namespace App\Http\Controllers;

use App\Models\AdminListingAudit;
use App\Models\City;
use App\Models\Country;
use App\Models\GoalkeeperProfile;
use App\Models\GoalkeeperVerificationRequest as VerificationRequest;
use App\Support\AccountDeletionFileCleanup;
use App\Support\GoalkeeperListingModeration;
use App\Support\GoalkeeperPricing;
use App\Support\ProfileAnalytics;
use App\Support\ProfilePhoto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class AdminGoalkeepersController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'country_id' => ['nullable', 'integer', 'exists:countries,id'],
            'city_id' => ['nullable', 'integer', 'exists:cities,id'],
            'visibility' => ['nullable', Rule::in(['public', 'admin_hidden', 'unpublished', 'profile_suspended', 'account_suspended'])],
            'reported' => ['nullable', Rule::in(['reported', 'clear'])],
            'verification' => ['nullable', Rule::in(['pending'])],
            'sort' => ['nullable', Rule::in(['name', 'created_at', 'updated_at'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);

        $query = GoalkeeperProfile::query()->with(['city.country', 'additionalCities', 'user:id,name,email,is_suspended', 'verificationRequest'])
            ->withCount(['reports as open_reports_count' => fn ($reports) => $reports->where('status', 'open')]);
        if (! empty($filters['search'])) {
            $query->where('name', 'like', '%'.trim($filters['search']).'%');
        }
        if (! empty($filters['country_id'])) {
            $query->whereHas('city', fn ($cities) => $cities->where('country_id', $filters['country_id']));
        }
        if (! empty($filters['city_id'])) {
            $query->servingCity((int) $filters['city_id']);
        }
        match ($filters['visibility'] ?? null) {
            'public' => $query->whereIn('id', GoalkeeperProfile::publiclyVisible()->select('id')),
            'admin_hidden' => $query->where('admin_hidden', true),
            'unpublished' => $query->where('is_published', false),
            'profile_suspended' => $query->where('is_suspended', true),
            'account_suspended' => $query->whereHas('user', fn ($users) => $users->where('is_suspended', true)),
            default => null,
        };
        if (($filters['reported'] ?? null) === 'reported') {
            $query->whereHas('reports', fn ($reports) => $reports->where('status', 'open'));
        } elseif (($filters['reported'] ?? null) === 'clear') {
            $query->whereDoesntHave('reports', fn ($reports) => $reports->where('status', 'open'));
        }
        if (($filters['verification'] ?? null) === 'pending') {
            $query->whereHas('verificationRequest', fn ($requests) => $requests->where('status', 'pending'));
        }

        $sort = $filters['sort'] ?? 'created_at';
        $direction = $filters['direction'] ?? 'desc';
        $profiles = $query->orderBy($sort, $direction)->orderBy('id', $direction)->paginate(25)->withQueryString();
        $visibleIds = GoalkeeperProfile::publiclyVisible()->whereIn('id', $profiles->getCollection()->pluck('id'))->pluck('id')->all();
        $visible = array_fill_keys($visibleIds, true);

        return Inertia::render('AdminGoalkeepers', [
            'profiles' => $profiles->through(fn (GoalkeeperProfile $profile) => [
                'id' => $profile->id, 'name' => $profile->name,
                'photo' => ProfilePhoto::url($profile->photo_path, $profile->photo_url),
                'city' => $profile->city ? $profile->serviceCities()->pluck('name')->join(', ') : null, 'country' => $profile->city?->country?->name,
                'createdAt' => $profile->created_at->toIso8601String(), 'updatedAt' => $profile->updated_at->toIso8601String(),
                'isPublished' => $profile->is_published, 'isSuspended' => $profile->is_suspended,
                'adminHidden' => $profile->admin_hidden, 'userSuspended' => $profile->user?->is_suspended ?? false,
                'isPubliclyVisible' => isset($visible[$profile->id]), 'openReports' => $profile->open_reports_count,
                'verificationPending' => $profile->verificationRequest?->status === 'pending',
            ]),
            'filters' => [
                'search' => $filters['search'] ?? '', 'country_id' => $filters['country_id'] ?? '',
                'city_id' => $filters['city_id'] ?? '', 'visibility' => $filters['visibility'] ?? '',
                'reported' => $filters['reported'] ?? '', 'sort' => $sort, 'direction' => $direction,
                'verification' => $filters['verification'] ?? '',
            ],
            'countries' => Country::query()->orderByRaw(GoalkeeperPricing::COUNTRY_ORDER)->orderBy('name')->get(['id', 'name']),
            'cities' => City::query()->when($filters['country_id'] ?? null, fn ($cities, $countryId) => $cities->where('country_id', $countryId))
                ->orderBy('name')->get(['id', 'country_id', 'name']),
        ]);
    }

    public function show(GoalkeeperProfile $profile, ProfileAnalytics $analytics)
    {
        $profile->load(['city.country', 'additionalCities', 'user:id,name,email,is_suspended', 'weeklyHours', 'upcomingAvailabilities', 'upcomingAvailabilityExceptions']);
        $reports = $profile->reports()->latest('id')->limit(50)->get(['id', 'reason', 'details', 'status', 'created_at']);
        $audits = $profile->adminListingAudits()->with('actor:id,name')->latest('id')->limit(50)->get();
        $verificationRequest = $profile->verificationRequest;
        $publiclyVisible = GoalkeeperProfile::publiclyVisible()->whereKey($profile->id)->exists();

        return Inertia::render('AdminGoalkeeperDetails', [
            'activity' => $analytics->dashboard($profile),
            'profile' => [
                'id' => $profile->id, 'name' => $profile->name, 'slug' => $profile->slug,
                'bio' => $profile->bio, 'photo' => ProfilePhoto::url($profile->photo_path, $profile->photo_url),
                'price' => $profile->price_cents / 100, 'currency' => $profile->currency,
                'experienceYears' => $profile->experience_years, 'languages' => $profile->languages ?? [],
                'formats' => $profile->matchFormats()->inPreferredOrder()->pluck('code'),
                'city' => $profile->city ? $profile->serviceCities()->pluck('name')->join(', ') : null, 'country' => $profile->city?->country?->name,
                'user' => $profile->user ? ['id' => $profile->user->id, 'name' => $profile->user->name, 'email' => $profile->user->email, 'isSuspended' => $profile->user->is_suspended] : null,
                'isPublished' => $profile->is_published, 'isSuspended' => $profile->is_suspended,
                'adminHidden' => $profile->admin_hidden, 'isPubliclyVisible' => $publiclyVisible,
                'isFeatured' => (bool) $profile->is_featured, 'isVerified' => $profile->verified_at !== null,
                'verificationRequest' => $verificationRequest ? [
                    'status' => $verificationRequest->status,
                    'submittedAt' => $verificationRequest->submitted_at->toIso8601String(),
                    'reviewedAt' => $verificationRequest->reviewed_at?->toIso8601String(),
                    'reviewNote' => $verificationRequest->review_note,
                    'hasDocument' => $verificationRequest->document_path !== null
                        && Storage::disk('identity')->exists($verificationRequest->document_path),
                    'hasSelfie' => $verificationRequest->selfie_path !== null
                        && Storage::disk('identity')->exists($verificationRequest->selfie_path),
                ] : null,
                'createdAt' => $profile->created_at->toIso8601String(), 'updatedAt' => $profile->updated_at->toIso8601String(),
                'weeklyHours' => $profile->weeklyHours->map(fn ($hour) => ['weekday' => $hour->weekday, 'start' => substr($hour->start_time, 0, 5), 'end' => substr($hour->end_time, 0, 5),
                    'city' => $profile->serviceCities()->whereIn('id', $hour->offeredCityIds($profile->serviceCityIds()))->pluck('name')->join(' · ')]),
                'upcomingAvailabilities' => $profile->upcomingAvailabilities->take(30)->map(fn ($row) => $row->available_on->toDateString())->values(),
                'upcomingExceptions' => $profile->upcomingAvailabilityExceptions->take(30)->map(fn ($row) => $row->unavailable_on->toDateString())->values(),
            ],
            'reports' => $reports->map(fn ($report) => ['id' => $report->id, 'reason' => $report->reason, 'details' => $report->details, 'status' => $report->status, 'createdAt' => $report->created_at->toIso8601String()]),
            'moderationHistory' => $audits->map(fn (AdminListingAudit $audit) => ['id' => $audit->id, 'action' => $audit->action, 'reason' => $audit->reason, 'actorName' => $audit->actor?->name, 'createdAt' => $audit->created_at->toIso8601String()]),
        ]);
    }

    public function moderate(Request $request, GoalkeeperProfile $profile, GoalkeeperListingModeration $moderation)
    {
        $data = $request->validate([
            'hidden' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        $moderation->setHidden($profile, $request->user(), (bool) $data['hidden'], $data['reason']);

        return back()->with('status', $data['hidden'] ? __('Listimi u fsheh.') : __('Listimi u rikthye.'));
    }

    public function highlight(Request $request, GoalkeeperProfile $profile)
    {
        $data = $request->validate([
            'field' => ['required', Rule::in(['featured', 'verified'])],
            'value' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ]);
        $on = (bool) $data['value'];
        if ($data['field'] === 'verified' && $on) {
            throw ValidationException::withMessages(['field' => __('Verifikimi i ri duhet të vijë nga një kërkesë me dokument.')]);
        }

        DB::transaction(function () use ($request, $profile, $data, $on) {
            $locked = GoalkeeperProfile::whereKey($profile->id)->lockForUpdate()->firstOrFail();
            if ($data['field'] === 'featured') {
                if ((bool) $locked->is_featured === $on) {
                    return;
                }
                $locked->forceFill(['is_featured' => $on])->save();
            } else {
                if (($locked->verified_at !== null) === $on) {
                    return;
                }
                $locked->forceFill(['verified_at' => $on ? now() : null])->save();
            }
            AdminListingAudit::create([
                'goalkeeper_profile_id' => $locked->id,
                'actor_id' => $request->user()->id,
                'action' => ($on ? '' : 'un').$data['field'],
                'reason' => trim($data['reason']),
                'created_at' => now(),
            ]);
        });

        return back()->with('status', __('Profili u përditësua.'));
    }

    public function verificationDocument(Request $request, GoalkeeperProfile $profile): Response
    {
        // The ID photo and the selfie are kept (encrypted) after the review, so they can be opened again later.
        $selfie = $request->query('kind') === 'selfie';
        $submission = $profile->verificationRequest;
        $path = $selfie ? $submission?->selfie_path : $submission?->document_path;
        $mime = $selfie ? $submission?->selfie_mime : $submission?->document_mime;
        abort_unless($submission && $path && preg_match('/^[a-f0-9-]{36}\.(png|jpg)$/D', $path)
            && Storage::disk('identity')->exists($path), 404);
        AdminListingAudit::create([
            'goalkeeper_profile_id' => $profile->id, 'actor_id' => $request->user()->id,
            'action' => 'verification_viewed', 'reason' => $selfie ? 'Admin opened the private verification selfie.' : 'Admin opened private identity document.', 'created_at' => now(),
        ]);

        return response(Crypt::decryptString(Storage::disk('identity')->get($path)), 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="'.($selfie ? 'verification-selfie.' : 'identity-document.').pathinfo($path, PATHINFO_EXTENSION).'"',
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store, private',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    public function reviewVerification(Request $request, GoalkeeperProfile $profile)
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'note' => ['required', 'string', 'min:10', 'max:500'],
        ]);
        DB::transaction(function () use ($request, $profile, $data) {
            $submission = VerificationRequest::where('goalkeeper_profile_id', $profile->id)->lockForUpdate()->firstOrFail();
            abort_unless($submission->status === 'pending', 409);
            $lockedProfile = GoalkeeperProfile::whereKey($profile->id)->lockForUpdate()->firstOrFail();
            $approved = $data['decision'] === 'approve';
            if ($approved && (! $submission->document_path || ! Storage::disk('identity')->exists($submission->document_path))) {
                throw ValidationException::withMessages(['decision' => __('Dokumenti mungon. Kërko që portieri ta dërgojë sërish.')]);
            }
            // The photos stay in encrypted private storage as proof of the check; they are removed when the keeper
            // cancels a pending request, sends a new one, or deletes the account.
            $submission->forceFill([
                'status' => $approved ? 'approved' : 'rejected',
                'reviewed_at' => now(), 'reviewed_by' => $request->user()->id, 'review_note' => trim($data['note']),
            ])->save();
            if ($approved) {
                $lockedProfile->forceFill(['verified_at' => now()])->save();
            }
            AdminListingAudit::create([
                'goalkeeper_profile_id' => $lockedProfile->id, 'actor_id' => $request->user()->id,
                'action' => $approved ? 'verified' : 'verify_rejected',
                'reason' => mb_substr('ID review: '.trim($data['note']), 0, 500), 'created_at' => now(),
            ]);

        });

        return back()->with('status', $data['decision'] === 'approve'
            ? __('Kërkesa u pranua dhe shenja e verifikimit u aktivizua.')
            : __('Kërkesa u refuzua.'));
    }

    /**
     * Deletes the kept ID photo and selfie when the keeper asks for it (privacy policy: "can ask by email for them
     * to be deleted sooner"). The decision, status and badge stay; the admin removes the badge separately if needed.
     */
    public function deleteVerificationPhotos(Request $request, GoalkeeperProfile $profile, AccountDeletionFileCleanup $cleanup)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']]);
        $paths = DB::transaction(function () use ($request, $profile, $data) {
            $submission = VerificationRequest::where('goalkeeper_profile_id', $profile->id)->lockForUpdate()->firstOrFail();
            abort_if($submission->status === 'pending', 409);
            $paths = array_values(array_filter([$submission->document_path, $submission->selfie_path]));
            abort_if($paths === [], 404);
            $submission->forceFill(['document_path' => null, 'document_mime' => null, 'selfie_path' => null, 'selfie_mime' => null])->save();
            AdminListingAudit::create([
                'goalkeeper_profile_id' => $profile->id, 'actor_id' => $request->user()->id,
                'action' => 'verification_photos_deleted', 'reason' => mb_substr(trim($data['reason']), 0, 500), 'created_at' => now(),
            ]);

            return $paths;
        });
        foreach ($paths as $path) {
            if ($cleanupId = $cleanup->enqueue('identity', $path)) {
                $cleanup->process($cleanupId);
            }
        }

        return back()->with('status', __('Fotografitë e verifikimit u fshinë.'));
    }
}
