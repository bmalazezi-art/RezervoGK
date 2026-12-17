<?php

namespace App\Http\Middleware;

use App\Models\GoalkeeperMatch;
use App\Models\GoalkeeperVerificationRequest;
use App\Models\PlatformSetting;
use App\Models\SponsorEnquiry;
use App\Support\LaunchModel;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'locale' => app()->getLocale(),
            'freeLaunch' => LaunchModel::isFree(),
            'platformAnnouncement' => fn () => (string) PlatformSetting::value('announcement_'.app()->getLocale(), ''),
            'auth' => fn () => ['user' => $request->user()?->only(['id', 'name', 'email']), 'canReviewPayments' => ! LaunchModel::isFree() && ($request->user()?->can('review-payments') ?? false), 'canReviewReports' => $request->user()?->can('review-reports') ?? false, 'canManageSystem' => $request->user()?->can('manage-system-settings') ?? false,
                // Shown as a count next to "Verifikimet" in the admin menu.
                'pendingVerifications' => ($request->user()?->can('review-reports') ?? false)
                    ? GoalkeeperVerificationRequest::where('status', 'pending')->whereHas('profile')->count() : 0,
                'pendingMatches' => ($request->user()?->can('review-reports') ?? false) ? GoalkeeperMatch::awaitingReview()->count() : 0,
                'pendingEnquiries' => ($request->user()?->can('manage-system-settings') ?? false) ? SponsorEnquiry::whereNull('handled_at')->count() : 0],
            'flash' => fn () => ['status' => $request->session()->get('status')],
        ];
    }
}
