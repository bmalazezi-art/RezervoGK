<?php

namespace App\Http\Controllers;

use App\Models\GoalkeeperProfile;
use App\Models\GoalkeeperVerificationRequest as VerificationRequest;
use App\Support\AccountDeletionFileCleanup;
use App\Support\PrivateIdentityDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class GoalkeeperVerificationController extends Controller
{
    public function store(Request $request, GoalkeeperProfile $keeper, PrivateIdentityDocument $documents): RedirectResponse
    {
        abort_unless($request->user()->id === $keeper->user_id, 403);
        Gate::authorize('update', $keeper);
        $request->validate([
            'identity_document' => PrivateIdentityDocument::rules(),
            'selfie_document' => PrivateIdentityDocument::rules(),
            'consent' => ['required', 'accepted'],
        ]);
        if ($keeper->verified_at) {
            throw ValidationException::withMessages(['identity_document' => __('Profili yt është verifikuar tashmë.')]);
        }

        [$path, $mime] = $documents->store($request->file('identity_document'));
        try {
            [$selfiePath, $selfieMime] = $documents->store($request->file('selfie_document'), 'selfie_document');
        } catch (\Throwable $exception) {
            $documents->delete($path);
            throw $exception;
        }
        try {
            // A new request after a rejection or cancellation replaces the photos of the earlier one.
            $replaced = DB::transaction(function () use ($keeper, $request, $path, $mime, $selfiePath, $selfieMime) {
                GoalkeeperProfile::whereKey($keeper->id)->lockForUpdate()->firstOrFail();
                $submission = VerificationRequest::where('goalkeeper_profile_id', $keeper->id)->lockForUpdate()->first();
                if ($submission?->status === 'pending') {
                    throw ValidationException::withMessages(['identity_document' => __('Kërkesa jote është ende në shqyrtim.')]);
                }
                $replaced = array_filter([$submission?->document_path, $submission?->selfie_path]);
                VerificationRequest::updateOrCreate(['goalkeeper_profile_id' => $keeper->id], [
                    'user_id' => $request->user()->id,
                    'status' => 'pending', 'document_path' => $path, 'document_mime' => $mime,
                    'selfie_path' => $selfiePath, 'selfie_mime' => $selfieMime,
                    'submitted_at' => now(), 'consented_at' => now(), 'reviewed_at' => null, 'reviewed_by' => null, 'review_note' => null,
                ]);

                return $replaced;
            });
        } catch (\Throwable $exception) {
            $documents->delete($path);
            $documents->delete($selfiePath);
            throw $exception;
        }
        array_map(fn (string $old) => $documents->delete($old), $replaced);

        return to_route('dashboard')->with('status', __('Kërkesa për verifikim u dërgua.'));
    }

    public function cancel(Request $request, GoalkeeperProfile $keeper, AccountDeletionFileCleanup $cleanup): RedirectResponse
    {
        abort_unless($request->user()->id === $keeper->user_id, 403);
        Gate::authorize('update', $keeper);
        $paths = DB::transaction(function () use ($keeper) {
            $submission = VerificationRequest::where('goalkeeper_profile_id', $keeper->id)->lockForUpdate()->firstOrFail();
            abort_unless($submission->status === 'pending', 409);
            $paths = array_filter([$submission->document_path, $submission->selfie_path]);
            $submission->forceFill(['status' => 'cancelled', 'document_path' => null, 'document_mime' => null, 'selfie_path' => null, 'selfie_mime' => null])->save();

            return $paths;
        });
        foreach ($paths as $file) {
            if ($cleanupId = $cleanup->enqueue('identity', $file)) {
                $cleanup->process($cleanupId);
            }
        }

        return to_route('dashboard')->with('status', __('Kërkesa u anulua dhe fotografitë u fshinë.'));
    }
}
