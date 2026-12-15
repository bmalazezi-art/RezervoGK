<?php

namespace Tests\Feature;

use App\Models\GoalkeeperProfile;
use App\Models\GoalkeeperVerificationRequest;
use App\Models\User;
use App\Support\AccountDeleter;
use Database\Seeders\GoalkeeperDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GoalkeeperVerificationTest extends TestCase
{
    use RefreshDatabase;

    private GoalkeeperProfile $profile;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite()->seed(GoalkeeperDemoSeeder::class);
        Storage::fake('identity');
        $this->owner = User::factory()->create();
        $this->profile = GoalkeeperProfile::firstOrFail();
        $this->profile->forceFill(['user_id' => $this->owner->id, 'verified_at' => null])->save();
    }

    private function upload(?User $as = null, array $data = [])
    {
        $this->flushSession();

        return $this->actingAs($as ?? $this->owner)->post("/keepers/{$this->profile->id}/verification-request", [
            'identity_document' => UploadedFile::fake()->image('id.jpg', 1200, 800),
            'selfie_document' => UploadedFile::fake()->image('selfie.jpg', 900, 1200), 'consent' => true, ...$data,
        ]);
    }

    private function asAdmin(): User
    {
        $this->flushSession();

        return User::factory()->create(['is_admin' => true]);
    }

    public function test_owner_sends_an_encrypted_document_that_only_an_admin_can_open(): void
    {
        $this->upload()->assertRedirect('/dashboard')->assertSessionHasNoErrors();
        $request = GoalkeeperVerificationRequest::firstOrFail();
        $this->assertSame('pending', $request->status);
        $stored = Storage::disk('identity')->get($request->document_path);
        $this->assertStringNotContainsString('JFIF', $stored, 'the document must not be stored as a plain image');
        $this->assertNotEmpty(Crypt::decryptString($stored));
        $this->assertNotEmpty(Crypt::decryptString(Storage::disk('identity')->get($request->selfie_path)));

        $this->flushSession();
        $this->actingAs($this->owner)->get("/admin/goalkeepers/{$this->profile->id}/verification-document")->assertForbidden();
        $this->assertNotSame(200, $this->get("/storage/{$request->document_path}")->status(), 'the document is never served as a public file');

        $admin = $this->asAdmin();
        $this->actingAs($admin)->get("/admin/goalkeepers/{$this->profile->id}/verification-document")->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($admin)->get("/admin/goalkeepers/{$this->profile->id}/verification-document?kind=selfie")->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename="verification-selfie.jpg"');
        $this->assertDatabaseHas('admin_listing_audits', ['goalkeeper_profile_id' => $this->profile->id, 'action' => 'verification_viewed', 'actor_id' => $admin->id]);
    }

    public function test_a_request_needs_consent_and_cannot_be_sent_twice_while_pending_or_by_someone_else(): void
    {
        $this->upload(data: ['consent' => false])->assertSessionHasErrors('consent');
        $this->upload(data: ['selfie_document' => null])->assertSessionHasErrors('selfie_document');
        $this->upload(User::factory()->create())->assertForbidden();
        $this->upload()->assertSessionHasNoErrors();
        $this->upload()->assertSessionHasErrors('identity_document');
        $this->assertSame(1, GoalkeeperVerificationRequest::count());
        $this->assertCount(2, Storage::disk('identity')->allFiles());
    }

    public function test_approving_sets_the_badge_and_keeps_both_photos_as_proof(): void
    {
        $this->upload();
        $admin = $this->asAdmin();
        $this->actingAs($admin)->patch("/admin/goalkeepers/{$this->profile->id}/verification", ['decision' => 'approve', 'note' => 'Name and photo match the ID.'])->assertRedirect();

        $this->assertNotNull($this->profile->fresh()->verified_at);
        $request = GoalkeeperVerificationRequest::firstOrFail();
        $this->assertSame('approved', $request->status);
        $this->assertNotNull($request->document_path);
        $this->assertNotNull($request->selfie_path);
        $this->assertCount(2, Storage::disk('identity')->allFiles());
        $this->actingAs($admin)->get("/admin/goalkeepers/{$this->profile->id}/verification-document")->assertOk();
        $this->actingAs($admin)->get("/admin/goalkeepers/{$this->profile->id}/verification-document?kind=selfie")->assertOk();
        $this->upload()->assertSessionHasErrors('identity_document');
    }

    public function test_deleting_the_account_deletes_the_kept_photos(): void
    {
        $this->upload();
        $this->actingAs($this->asAdmin())->patch("/admin/goalkeepers/{$this->profile->id}/verification", ['decision' => 'approve', 'note' => 'Name and photo match the ID.']);
        $this->assertCount(2, Storage::disk('identity')->allFiles());

        app(AccountDeleter::class)->delete($this->owner->fresh());

        $this->assertSame([], Storage::disk('identity')->allFiles());
        $this->assertDatabaseCount('goalkeeper_verification_requests', 0);
    }

    public function test_rejecting_keeps_the_photos_until_the_keeper_sends_new_ones(): void
    {
        $this->upload();
        $this->actingAs($this->asAdmin())->patch("/admin/goalkeepers/{$this->profile->id}/verification", ['decision' => 'reject', 'note' => 'The photo on the ID is not readable.'])->assertRedirect();

        $this->assertNull($this->profile->fresh()->verified_at);
        $old = Storage::disk('identity')->allFiles();
        $this->assertCount(2, $old);
        $this->upload()->assertSessionHasNoErrors();
        $this->assertSame('pending', GoalkeeperVerificationRequest::firstOrFail()->status);
        $this->assertCount(2, Storage::disk('identity')->allFiles());
        $this->assertSame([], array_intersect($old, Storage::disk('identity')->allFiles()), 'the earlier photos are replaced');
    }

    public function test_the_keeper_can_cancel_a_pending_request_and_the_document_is_deleted(): void
    {
        $this->upload();
        $this->flushSession();
        $this->actingAs($this->owner)->delete("/keepers/{$this->profile->id}/verification-request")->assertRedirect('/dashboard');

        $this->assertSame('cancelled', GoalkeeperVerificationRequest::firstOrFail()->status);
        $this->assertSame([], Storage::disk('identity')->allFiles());
    }

    public function test_a_badge_cannot_be_switched_on_by_hand(): void
    {
        $this->actingAs($this->asAdmin())->patch("/admin/goalkeepers/{$this->profile->id}/highlight", ['field' => 'verified', 'value' => true, 'reason' => 'Looks fine to me.'])
            ->assertSessionHasErrors('field');
        $this->assertNull($this->profile->fresh()->verified_at);
    }

    public function test_an_admin_can_delete_the_kept_photos_on_request_and_the_badge_stays(): void
    {
        $this->upload();
        $admin = $this->asAdmin();
        $url = "/admin/goalkeepers/{$this->profile->id}/verification-photos";
        $this->actingAs($admin)->delete($url, ['reason' => 'Asked by email.'])->assertStatus(409);
        $this->actingAs($admin)->patch("/admin/goalkeepers/{$this->profile->id}/verification", ['decision' => 'approve', 'note' => 'Name and photo match the ID.']);

        $this->flushSession();
        $this->actingAs($this->owner)->delete($url, ['reason' => 'I want them gone now.'])->assertForbidden();
        $this->flushSession();
        $this->actingAs($admin)->delete($url, ['reason' => 'short'])->assertSessionHasErrors('reason');
        $this->assertCount(2, Storage::disk('identity')->allFiles());

        $this->actingAs($admin)->delete($url, ['reason' => 'The goalkeeper asked by email on 29.11.'])->assertRedirect();
        $this->assertSame([], Storage::disk('identity')->allFiles());
        $request = GoalkeeperVerificationRequest::firstOrFail();
        $this->assertNull($request->document_path);
        $this->assertNull($request->selfie_path);
        $this->assertSame('approved', $request->status);
        $this->assertNotNull($this->profile->fresh()->verified_at);
        $this->assertDatabaseHas('admin_listing_audits', ['goalkeeper_profile_id' => $this->profile->id, 'action' => 'id_photos_deleted', 'actor_id' => $admin->id]);
        // MySQL rejects actions longer than the column (string 20); SQLite in tests does not, so check it here.
        foreach (DB::table('admin_listing_audits')->pluck('action') as $action) {
            $this->assertLessThanOrEqual(20, strlen($action), "Audit action '{$action}' is longer than the 20-character column.");
        }
        $this->actingAs($admin)->get("/admin/goalkeepers/{$this->profile->id}/verification-document")->assertNotFound();
        $this->actingAs($admin)->delete($url, ['reason' => 'The goalkeeper asked by email again.'])->assertNotFound();
    }

    public function test_the_admin_queue_lists_requests_by_status_and_only_for_admins(): void
    {
        $this->upload();
        $this->flushSession();
        $this->actingAs($this->owner)->get('/admin/verifications')->assertForbidden();

        $admin = $this->asAdmin();
        $this->actingAs($admin)->get('/admin/verifications')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('AdminVerifications')->where('status', 'pending')->where('counts.pending', 1)
            ->where('requests.0.profile.id', $this->profile->id)->where('requests.0.hasDocument', true)->where('requests.0.hasSelfie', true)
            ->where('auth.pendingVerifications', 1));
        $this->actingAs($admin)->patch("/admin/goalkeepers/{$this->profile->id}/verification", ['decision' => 'approve', 'note' => 'Name and photo match the ID.']);
        $this->actingAs($admin)->get('/admin/verifications')->assertInertia(fn (Assert $page) => $page->has('requests', 0)->where('auth.pendingVerifications', 0));
        $this->actingAs($admin)->get('/admin/verifications?status=approved')->assertInertia(fn (Assert $page) => $page
            ->where('requests.0.profile.isVerified', true)->where('requests.0.reviewNote', 'Name and photo match the ID.'));
        $this->actingAs($admin)->get('/admin/verifications?status=nope')->assertSessionHasErrors('status');
    }
}
