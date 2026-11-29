<?php

namespace App\Http\Controllers;

use App\Models\GoalkeeperVerificationRequest as VerificationRequest;
use App\Support\ProfilePhoto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** One queue for profile verification requests, so the admin doesn't have to open every goalkeeper. */
class AdminVerificationsController extends Controller
{
    public const STATUSES = ['pending', 'approved', 'rejected'];

    public function index(Request $request)
    {
        $status = $request->validate(['status' => ['nullable', Rule::in(self::STATUSES)]])['status'] ?? 'pending';
        $requests = VerificationRequest::query()->with(['profile.city.country', 'user:id,name,email', 'reviewer:id,name'])
            ->where('status', $status)->whereHas('profile')
            ->orderBy($status === 'pending' ? 'submitted_at' : 'reviewed_at', $status === 'pending' ? 'asc' : 'desc')
            ->limit(100)->get();
        $exists = fn (?string $path) => $path !== null && Storage::disk('identity')->exists($path);

        return Inertia::render('AdminVerifications', [
            'status' => $status,
            'counts' => VerificationRequest::query()->whereHas('profile')->whereIn('status', self::STATUSES)
                ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')
                ->map(fn ($total) => (int) $total),
            'requests' => $requests->map(fn (VerificationRequest $item) => [
                'id' => $item->id,
                'profile' => [
                    'id' => $item->profile->id, 'name' => $item->profile->name, 'url' => '/p/'.$item->profile->slug,
                    'photo' => ProfilePhoto::url($item->profile->photo_path, $item->profile->photo_url),
                    'city' => $item->profile->city?->name, 'country' => $item->profile->city?->country?->name,
                    'isVerified' => $item->profile->verified_at !== null,
                ],
                'account' => $item->user ? ['name' => $item->user->name, 'email' => $item->user->email] : null,
                'submittedAt' => $item->submitted_at->toIso8601String(),
                'reviewedAt' => $item->reviewed_at?->toIso8601String(),
                'reviewer' => $item->reviewer?->name,
                'reviewNote' => $item->review_note,
                'hasDocument' => $exists($item->document_path),
                'hasSelfie' => $exists($item->selfie_path),
            ]),
        ]);
    }
}
