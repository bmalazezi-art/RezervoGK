<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\GoalkeeperMatch;
use App\Models\GoalkeeperProfile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GoalkeeperMatchesTest extends TestCase
{
    use RefreshDatabase;

    private GoalkeeperProfile $keeper;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(CarbonImmutable::parse('2026-12-16 12:00', 'Europe/Belgrade')); // a Wednesday
        $this->keeper = $this->keeper('Prishtinë');
    }

    private function keeper(string $city, array $changes = []): GoalkeeperProfile
    {
        $name = 'Keeper '.(GoalkeeperProfile::count() + 1);
        $profile = User::factory()->create()->goalkeeperProfile()->create([
            'name' => $name, 'slug' => str($name)->slug(), 'city_id' => City::where('name', $city)->value('id'), 'bio' => 'Bio.',
            'price_cents' => 1000, 'currency' => 'EUR', 'photo_url' => '/keeper-placeholder.svg', 'languages' => ['Shqip'],
        ]);
        $profile->forceFill($changes)->save();

        return $profile->fresh();
    }

    private function booking(array $changes = []): array
    {
        return ['played_on' => '2026-12-17', 'starts_at' => '20:00', 'city_id' => $this->keeper->city_id, 'venue' => 'Arena', ...$changes];
    }

    private function record(GoalkeeperProfile $keeper, string $date, array $changes = []): GoalkeeperMatch
    {
        return $keeper->matches()->create(['status' => 'completed', 'played_on' => $date, 'starts_at' => '20:00', 'city_id' => $keeper->city_id, ...$changes]);
    }

    private function contacts(GoalkeeperProfile $keeper, int $count): void
    {
        DB::table('goalkeeper_profile_analytics')->insert(['goalkeeper_profile_id' => $keeper->id, 'event_date' => '2026-12-10', 'event_type' => 'whatsapp', 'event_count' => $count]);
    }

    public function test_organisers_see_the_booked_time_but_not_the_pitch_and_the_day_stays_open(): void
    {
        foreach (range(1, 7) as $weekday) {
            $this->keeper->weeklyHours()->create(['weekday' => $weekday, 'start_time' => '18:00', 'end_time' => '23:00']);
        }
        $url = "/keepers/{$this->keeper->id}/matches";
        // Day, time and city are enough; pitch, price and notes are optional.
        $this->actingAs($this->keeper->user)->post($url, ['played_on' => '2026-12-16', 'starts_at' => '21:00', 'city_id' => $this->keeper->city_id, 'status' => 'completed'])->assertSessionHasNoErrors();
        $this->post($url, $this->booking(['price' => '12.50', 'notes' => 'Private note']))->assertSessionHasNoErrors()->assertRedirect('/dashboard');
        $match = GoalkeeperMatch::where('venue', 'Arena')->sole();
        $this->assertSame(['upcoming', 1250, 'EUR'], [$match->status, $match->price_cents, $match->currency]);

        $slots = [['date' => '2026-12-16', 'day' => 'today', 'time' => '21:00', 'city' => 'Prishtinë'], ['date' => '2026-12-17', 'day' => 'tomorrow', 'time' => '20:00', 'city' => 'Prishtinë']];
        $this->get("/keepers/{$this->keeper->id}")->assertDontSee('Private note')->assertDontSee('Arena')
            ->assertInertia(fn (Assert $page) => $page->where('keeper.bookedSlots', $slots)->where('keeper.availabilityKind', 'today')->where('calendar.0.available', true));
        $this->get('/browse?city_id='.$this->keeper->city_id)->assertInertia(fn (Assert $page) => $page->where('keepers.0.bookedSlots', $slots));
        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('matches.counts', ['upcoming' => 2, 'completed' => 0, 'cancelled' => 0])->where('matches.items.1.price', '12.50'));

        $this->patch("$url/{$match->id}/status", ['status' => 'cancelled'])->assertSessionHasNoErrors();
        $this->travelTo(CarbonImmutable::parse('2026-12-16 22:05', 'Europe/Belgrade')); // the first match has ended
        $this->get("/keepers/{$this->keeper->id}")->assertInertia(fn (Assert $page) => $page->where('keeper.bookedSlots', []));
    }

    public function test_only_played_matches_can_be_completed_and_counted(): void
    {
        $url = "/keepers/{$this->keeper->id}/matches";
        $this->actingAs($this->keeper->user)->post($url, $this->booking(['played_on' => '2026-12-16']))->assertSessionHasNoErrors();
        $match = GoalkeeperMatch::sole();
        $this->patch("$url/{$match->id}/status", ['status' => 'completed'])->assertSessionHasErrors('status');
        $this->travelTo(CarbonImmutable::parse('2026-12-17 10:00', 'Europe/Belgrade'));
        $this->assertSame('upcoming', $match->fresh()->status); // never completed automatically
        $this->get("/keepers/{$this->keeper->id}")->assertInertia(fn (Assert $page) => $page->where('matches', ['completed' => 0, 'recent' => []]));
        $this->patch("$url/{$match->id}/status", ['status' => 'completed'])->assertSessionHasNoErrors();
        $this->get("/keepers/{$this->keeper->id}")->assertInertia(fn (Assert $page) => $page->where('matches.completed', 1)
            ->where('matches.recent', [['id' => $match->id, 'date' => '2026-12-16', 'city' => 'Prishtinë']]));
        // Details of a past match can still change, but a cancelled one cannot come back once its day is over.
        $this->put("$url/{$match->id}", $this->booking(['played_on' => '2026-12-16', 'venue' => 'New pitch']))->assertSessionHasNoErrors();
        $this->patch("$url/{$match->id}/status", ['status' => 'cancelled'])->assertSessionHasNoErrors();
        $this->patch("$url/{$match->id}/status", ['status' => 'completed'])->assertSessionHasErrors('status');
    }

    public function test_bookings_are_only_for_today_or_tomorrow_and_cannot_overlap(): void
    {
        $url = "/keepers/{$this->keeper->id}/matches";
        $this->actingAs($this->keeper->user);
        foreach (['2026-12-15', '2026-12-18', '2025-12-16'] as $date) {
            $this->post($url, $this->booking(['played_on' => $date]))->assertSessionHasErrors('played_on');
        }
        foreach (['19:30', '11:00', '00:00'] as $time) {
            $this->post($url, $this->booking(['starts_at' => $time]))->assertSessionHasErrors('starts_at');
        }
        $this->post($url, $this->booking(['played_on' => '2026-12-16', 'starts_at' => '23:00']))->assertSessionHasNoErrors();
        $this->post($url, $this->booking(['played_on' => '2026-12-16', 'starts_at' => '23:00']))->assertSessionHasErrors('starts_at');
        $this->post($url, $this->booking(['city_id' => City::where('name', 'Tiranë')->value('id')]))->assertSessionHasErrors('city_id');
        $this->assertDatabaseCount('goalkeeper_matches', 1);
    }

    public function test_the_third_booking_of_a_day_waits_for_an_admin_and_a_fourth_is_refused(): void
    {
        $url = "/keepers/{$this->keeper->id}/matches";
        $this->actingAs($this->keeper->user);
        foreach (['17:00', '19:00', '21:00'] as $time) {
            $this->post($url, $this->booking(['played_on' => '2026-12-16', 'starts_at' => $time]))->assertSessionHasNoErrors();
        }
        $this->post($url, $this->booking(['played_on' => '2026-12-16', 'starts_at' => '23:00']))->assertSessionHasErrors('played_on');
        [$first, , $third] = GoalkeeperMatch::orderBy('id')->get()->all();
        $this->assertSame([false, false, true], GoalkeeperMatch::orderBy('id')->pluck('needs_review')->all());
        $times = fn () => collect($this->get("/keepers/{$this->keeper->id}")->inertiaProps('keeper.bookedSlots'))->pluck('time')->all();
        $this->assertSame(['17:00', '19:00'], $times());
        $this->get('/admin/matches')->assertForbidden();
        $this->patch("/admin/matches/{$third->id}", ['decision' => 'approve'])->assertForbidden();

        $this->travelTo(CarbonImmutable::parse('2026-12-16 21:30', 'Europe/Belgrade'));
        $this->patch("$url/{$third->id}/status", ['status' => 'completed'])->assertSessionHasErrors('status');
        $this->put("$url/{$third->id}", $this->booking(['played_on' => '2026-12-16', 'starts_at' => '20:00']))->assertSessionHasNoErrors();
        $this->assertTrue($third->fresh()->needs_review);

        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->get('/admin/matches')->assertInertia(fn (Assert $page) => $page->component('AdminMatches')->has('matches', 1)
            ->where('matches.0.sameDay', ['17:00 Prishtinë', '19:00 Prishtinë'])->where('auth.pendingMatches', 1));
        $this->patch("/admin/matches/{$third->id}", ['decision' => 'reject'])->assertRedirect('/admin/matches');
        $this->assertSame('cancelled', $third->fresh()->status);
        $this->patch("/admin/matches/{$third->id}", ['decision' => 'approve'])->assertNotFound();

        // Opening the rejected booking again does not get around the approval.
        $this->actingAs($this->keeper->user)->patch("$url/{$third->id}/status", ['status' => 'upcoming'])->assertSessionHasNoErrors();
        $this->assertTrue($third->fresh()->needs_review);
        $this->actingAs($admin)->patch("/admin/matches/{$third->id}", ['decision' => 'approve']);
        $this->actingAs($this->keeper->user)->patch("$url/{$third->id}/status", ['status' => 'completed'])->assertSessionHasNoErrors();
        $this->assertFalse($third->fresh()->needs_review);
        $this->patch("$url/{$first->id}/status", ['status' => 'completed'])->assertSessionHasNoErrors();
        $this->assertFalse($first->fresh()->needs_review);

        // With one booking fewer, the waiting one no longer needs an approval.
        foreach (['cancel', 'delete'] as $action) {
            GoalkeeperMatch::query()->delete();
            foreach (['17:00', '19:00', '21:00'] as $time) {
                $this->post($url, $this->booking(['starts_at' => $time]))->assertSessionHasNoErrors();
            }
            $this->assertSame(1, GoalkeeperMatch::awaitingReview()->count());
            $one = GoalkeeperMatch::orderBy('id')->first();
            $action === 'cancel' ? $this->patch("$url/{$one->id}/status", ['status' => 'cancelled']) : $this->delete("$url/{$one->id}");
            $this->assertSame(0, GoalkeeperMatch::awaitingReview()->count());
        }
    }

    public function test_admins_see_how_goalkeepers_use_got_booked(): void
    {
        $other = $this->keeper('Prizren', ['name' => 'Bajram']);
        $this->keeper('Prizren');
        $this->record($other, '2026-12-01')->forceFill(['created_at' => '2026-12-01 10:00'])->save();
        // 23:30 UTC on the 14th is already the 15th in Kosovo.
        $this->record($other, '2026-12-15')->forceFill(['created_at' => '2026-12-14 23:30'])->save();
        $this->record($other, '2026-12-15', ['status' => 'upcoming', 'starts_at' => '22:00'])->forceFill(['created_at' => '2026-12-15 10:00'])->save();
        $this->record($other, '2026-12-16', ['status' => 'cancelled']);
        $this->record($this->keeper, '2026-12-17', ['status' => 'upcoming']);

        $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/admin/matches')->assertInertia(fn (Assert $page) => $page->component('AdminMatches')->has('matches', 0)
            ->where('totals', ['today' => 2, 'week' => 4, 'recorded' => 5, 'played' => 2, 'keepers' => 2, 'allKeepers' => 3])
            ->has('days', 14)->where('days.0', ['date' => '2026-12-16', 'count' => 2])->where('days.1', ['date' => '2026-12-15', 'count' => 2])
            ->has('keepers.data', 2)->where('keepers.data.0', ['id' => $other->id, 'name' => 'Bajram', 'city' => 'Prizren', 'recorded' => 4, 'week' => 3, 'played' => 2,
                'upcoming' => 0, 'unconfirmed' => 1, 'cancelled' => 1, 'last' => '2026-12-16'])
            ->has('recent', 5)->where('recent.0.status', 'upcoming')->where('recent.1.status', 'cancelled')->where('recent.2.status', 'unconfirmed')->missing('recent.0.venue'));
        $this->get('/admin/matches?search=bajr')->assertInertia(fn (Assert $page) => $page->has('keepers.data', 1)->where('totals.keepers', 2));
    }

    public function test_goalkeepers_can_only_touch_their_own_matches(): void
    {
        $match = $this->record($this->keeper, '2026-12-10');
        $other = $this->keeper('Prizren');
        $url = "/keepers/{$this->keeper->id}/matches";
        $this->post($url, $this->booking())->assertRedirect('/login');
        $this->actingAs($other->user)->post($url, $this->booking())->assertForbidden();
        foreach ([$url => 403, "/keepers/{$other->id}/matches" => 404] as $path => $status) {
            $this->put("$path/{$match->id}", $this->booking())->assertStatus($status);
            $this->patch("$path/{$match->id}/status", ['status' => 'cancelled'])->assertStatus($status);
            $this->delete("$path/{$match->id}")->assertStatus($status);
        }
        $this->assertSame('completed', $match->fresh()->status);
        $this->actingAs($this->keeper->user)->delete("$url/{$match->id}")->assertRedirect('/dashboard');
        $this->assertDatabaseCount('goalkeeper_matches', 0);
    }

    public function test_rankings_use_completed_bookings_backed_by_contacts(): void
    {
        $backed = $this->keeper('Prizren');
        $tirana = $this->keeper('Tiranë', ['verified_at' => now()]);
        $hidden = $this->keeper('Prishtinë', ['is_published' => false]);
        foreach (['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11', '2026-12-12', '2026-12-13'] as $date) {
            $this->record($this->keeper, $date); // seven in one week, no contacts: 5 count x 4 + 10
            $this->record($hidden, $date);
        }
        foreach (['2026-12-01', '2026-12-08', '2026-11-20'] as $date) {
            $this->record($backed, $date); // 3 backed x 10 + 10
        }
        $this->contacts($backed, 3);
        $this->record($backed, '2026-12-15', ['status' => 'cancelled']);
        $this->record($tirana, '2026-11-20'); // 4 + 15 verified + 10 recent

        $this->get('/rankings')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Rankings')
            ->where('groups', fn ($groups) => $groups->pluck('country')->all() === ['Kosovë', 'Shqipëri', 'Maqedoni e Veriut'])
            ->where('groups.0.keepers', fn ($rows) => $rows->pluck('id')->all() === [$backed->id, $this->keeper->id] && $rows->pluck('score')->all() === [40, 30])
            ->where('groups.1.keepers.0.score', 29)->where('groups.1.keepers.0.verified', true)->where('groups.2.keepers', []));
        $this->get('/rankings?category=booked')->assertInertia(fn (Assert $page) => $page->where('groups.0.keepers.0.id', $this->keeper->id)->where('groups.0.keepers.0.bookings', 5));
        $this->get('/rankings?category=active')->assertInertia(fn (Assert $page) => $page->where('groups.0.keepers.0.id', $backed->id)->where('groups.0.keepers.0.activeWeeks', 3));
        $this->get('/rankings?category=month')->assertInertia(fn (Assert $page) => $page->where('filters.period', 'month')->has('groups.0.keepers', 2)->where('previousWinner.id', $tirana->id));
        $this->get('/rankings?city_id='.$backed->city_id)->assertInertia(fn (Assert $page) => $page->has('groups.0.keepers', 1)->where('filters.country_id', (string) $backed->city->country_id));
        $this->get('/rankings?category=nope')->assertSessionHasErrors('category');
    }
}
