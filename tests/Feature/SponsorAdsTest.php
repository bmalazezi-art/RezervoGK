<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\GoalkeeperProfile;
use App\Models\SponsorAd;
use App\Models\SponsorEnquiry;
use App\Models\User;
use App\Support\AvailabilityCalendar;
use Database\Seeders\GoalkeeperDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SponsorAdsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite()->seed(GoalkeeperDemoSeeder::class);
    }

    private function superAdmin(): User
    {
        return User::factory()->create(['is_admin' => true, 'email' => User::SUPER_ADMIN_EMAIL]);
    }

    private function ad(array $changes = []): SponsorAd
    {
        return SponsorAd::create([
            'advertiser' => 'Sport Prizren', 'headline' => '-10% për portierët', 'link_url' => 'https://example.com/shop',
            'placement' => 'all', 'starts_on' => AvailabilityCalendar::today()->toDateString(), 'is_active' => true, ...$changes,
        ]);
    }

    public function test_only_the_super_admin_manages_ads_and_links_must_be_web_addresses(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/admin/sponsors')->assertForbidden();
        $admin = $this->superAdmin();
        $this->actingAs($admin)->get('/admin/sponsors')->assertOk()->assertInertia(fn (Assert $page) => $page->component('AdminSponsors')->has('ads', 0));

        $prizren = City::where('name', 'Prizren')->firstOrFail();
        $tirana = City::where('name', 'Tiranë')->firstOrFail();
        $base = ['advertiser' => 'Sport Prizren', 'headline' => 'Doreza të reja', 'placement' => 'browse', 'starts_on' => AvailabilityCalendar::today()->toDateString()];
        $this->actingAs($admin)->post('/admin/sponsors', [...$base, 'link_url' => 'javascript:alert(1)'])->assertSessionHasErrors('link_url');
        $this->actingAs($admin)->post('/admin/sponsors', [...$base, 'link_url' => 'https://example.com', 'country_id' => $prizren->country_id, 'city_id' => $tirana->id])->assertSessionHasErrors('city_id');
        $this->actingAs($admin)->post('/admin/sponsors', [...$base, 'link_url' => 'https://example.com', 'country_id' => $prizren->country_id, 'city_id' => $prizren->id,
            'logo' => UploadedFile::fake()->image('logo.png', 1200, 600), 'image' => UploadedFile::fake()->image('cover.jpg', 3000, 2000),
            'accent_color' => '#e30613', 'badge' => '-10%'])->assertSessionHasNoErrors()->assertRedirect();
        $this->actingAs($admin)->post('/admin/sponsors', [...$base, 'link_url' => 'https://example.com', 'accent_color' => 'red'])->assertSessionHasErrors('accent_color');

        $ad = SponsorAd::firstOrFail();
        $this->assertSame($prizren->id, $ad->city_id);
        $this->assertMatchesRegularExpression('/^sponsor-logos\/[a-f0-9-]{36}\.png$/', $ad->logo_path);
        Storage::disk('public')->assertExists($ad->logo_path);
        [$width] = getimagesizefromstring(Storage::disk('public')->get($ad->logo_path));
        $this->assertLessThanOrEqual(600, $width);
        $this->assertSame('#e30613', $ad->accent_color);
        $this->assertSame('-10%', $ad->badge);
        Storage::disk('public')->assertExists($ad->image_path);
        [$coverWidth] = getimagesizefromstring(Storage::disk('public')->get($ad->image_path));
        $this->assertSame(1600, $coverWidth);

        $this->actingAs($admin)->patch("/admin/sponsors/{$ad->id}/toggle")->assertRedirect();
        $this->assertFalse($ad->fresh()->is_active);
        $this->actingAs($admin)->delete("/admin/sponsors/{$ad->id}")->assertRedirect();
        $this->assertDatabaseCount('sponsor_ads', 0);
        Storage::disk('public')->assertMissing($ad->logo_path);
        Storage::disk('public')->assertMissing($ad->image_path);
    }

    public function test_ads_follow_placement_city_dates_and_the_on_off_switch(): void
    {
        $prizren = City::where('name', 'Prizren')->firstOrFail();
        $prishtina = City::where('name', 'Prishtinë')->firstOrFail();
        $local = $this->ad(['advertiser' => 'Fusha Arena', 'placement' => 'browse', 'country_id' => $prizren->country_id, 'city_id' => $prizren->id]);
        $this->ad(['advertiser' => 'Old offer', 'ends_on' => AvailabilityCalendar::today()->subDay()->toDateString(), 'starts_on' => AvailabilityCalendar::today()->subDays(10)->toDateString()]);
        $this->ad(['advertiser' => 'Paused', 'is_active' => false]);

        $this->get('/browse?city_id='.$prizren->id)->assertInertia(fn (Assert $page) => $page->where('sponsors.0.advertiser', 'Fusha Arena')->where('sponsors.0.url', "/ads/{$local->id}/go?slot=browse"));
        $this->get('/browse?city_id='.$prishtina->id)->assertInertia(fn (Assert $page) => $page->where('sponsors', []));
        $this->get('/portiere/prizren')->assertInertia(fn (Assert $page) => $page->where('sponsor.id', $local->id));
        $this->get('/portiere/prishtine')->assertInertia(fn (Assert $page) => $page->where('sponsor', null));
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('sponsor', null));

        $everywhere = $this->ad(['advertiser' => 'Sport Shop', 'placement' => 'profile']);
        $profile = GoalkeeperProfile::firstOrFail();
        $profile->forceFill(['user_id' => User::factory()->create()->id, 'is_published' => true])->save();
        $this->assertTrue(GoalkeeperProfile::publiclyVisible()->whereKey($profile->id)->exists());
        $this->get('/keepers/'.$profile->id)->assertInertia(fn (Assert $page) => $page->where('sponsor.id', $everywhere->id));
        $this->get('/browse?city_id='.$prizren->id)->assertInertia(fn (Assert $page) => $page->has('sponsors', 1)->where('sponsors.0.id', $local->id));
        $ranked = $this->ad(['advertiser' => 'Akademia', 'placement' => 'rankings']);
        $this->get('/rankings')->assertInertia(fn (Assert $page) => $page->where('sponsor.id', $ranked->id));
    }

    public function test_views_and_clicks_are_counted_once_a_day_per_visitor_without_robots_or_admins(): void
    {
        $ad = $this->ad(['link_url' => 'https://example.com/offer']);
        $stats = fn () => DB::table('sponsor_ad_stats')->where('sponsor_ad_id', $ad->id)->first();

        $this->get('/')->assertOk();
        $this->assertNull($stats(), 'Loading a page is not a view; the ad has to be on screen.');

        $this->post("/ads/{$ad->id}/seen")->assertNoContent();
        $this->post("/ads/{$ad->id}/seen")->assertNoContent();
        $this->get("/ads/{$ad->id}/go")->assertRedirect('https://example.com/offer?utm_source=gjejportier&utm_medium=sponsored&utm_campaign=site');
        $this->get("/ads/{$ad->id}/go")->assertRedirect('https://example.com/offer?utm_source=gjejportier&utm_medium=sponsored&utm_campaign=site');
        $this->assertSame(1, (int) $stats()->impressions);
        $this->assertSame(1, (int) $stats()->clicks);

        $this->flushSession();
        $this->withHeader('User-Agent', 'facebookexternalhit/1.1')->post("/ads/{$ad->id}/seen")->assertNoContent();
        $this->assertSame(1, (int) $stats()->impressions);

        $this->flushSession();
        $ad->update(['is_active' => false]);
        $this->withHeader('User-Agent', 'Mozilla/5.0')->post("/ads/{$ad->id}/seen")->assertNoContent();
        $this->post('/ads/999999/seen')->assertNoContent();
        $this->assertSame(1, (int) $stats()->impressions);

        $ad->update(['is_active' => true]);
        $this->actingAs(User::factory()->create(['is_admin' => true]))->post("/ads/{$ad->id}/seen")->assertNoContent();
        $this->assertSame(1, (int) $stats()->impressions);
    }

    public function test_a_search_shows_at_most_two_ads_and_never_the_same_business_twice(): void
    {
        $this->ad(['advertiser' => 'Sport Shop', 'headline' => 'A']);
        $this->ad(['advertiser' => 'Sport Shop', 'headline' => 'B']);
        $this->get('/browse')->assertInertia(fn (Assert $page) => $page->has('sponsors', 1));

        $this->ad(['advertiser' => 'Fusha Arena']);
        $this->ad(['advertiser' => 'Akademia']);
        $sponsors = $this->get('/browse')->viewData('page')['props']['sponsors'];
        $this->assertCount(2, $sponsors);
        $this->assertNotSame($sponsors[0]['advertiser'], $sponsors[1]['advertiser']);
    }

    public function test_a_business_can_ask_for_an_offer_and_only_the_super_admin_sees_it(): void
    {
        $this->get('/advertise')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Advertise')
            ->where('facts.keepers', GoalkeeperProfile::publiclyVisible()->count())->has('facts.cities')->has('facts.countries'));
        $valid = ['business' => ' Fusha  Arena ', 'contact' => '+383 44 000 000', 'placement' => 'browse', 'city' => 'Prizren', 'offer' => '-10%', 'consent' => true];

        $this->post('/advertise', [...$valid, 'consent' => false])->assertSessionHasErrors('consent');
        $this->post('/advertise', [...$valid, 'business' => '', 'placement' => 'popup'])->assertSessionHasErrors(['business', 'placement']);
        $this->post('/advertise', [...$valid, 'website' => 'http://spam.example'])->assertRedirect();
        $this->assertDatabaseCount('sponsor_enquiries', 0);

        $this->post('/advertise', $valid)->assertSessionHasNoErrors()->assertRedirect();
        $enquiry = SponsorEnquiry::sole();
        $this->assertSame('Fusha Arena', $enquiry->business);
        $this->assertNotNull($enquiry->contact_consent_at);

        $this->actingAs(User::factory()->create(['is_admin' => true]))->patch("/admin/sponsor-enquiries/{$enquiry->id}")->assertForbidden();
        $admin = $this->superAdmin();
        $this->actingAs($admin)->get('/admin/sponsors')->assertInertia(fn (Assert $page) => $page->where('enquiries.0.business', 'Fusha Arena')->where('auth.pendingEnquiries', 1));
        $this->actingAs($admin)->patch("/admin/sponsor-enquiries/{$enquiry->id}")->assertRedirect();
        $this->assertNotNull($enquiry->fresh()->handled_at);
        $this->actingAs($admin)->delete("/admin/sponsor-enquiries/{$enquiry->id}")->assertRedirect();
        $this->assertDatabaseCount('sponsor_enquiries', 0);
    }

    public function test_enquiries_are_limited_per_visitor_address(): void
    {
        $data = ['business' => 'Arena', 'contact' => 'arena@example.com', 'placement' => 'all', 'consent' => true];
        foreach (range(1, 5) as $ignored) {
            $this->post('/advertise', $data)->assertRedirect();
        }
        $this->post('/advertise', $data)->assertTooManyRequests();
    }

    public function test_a_pitch_is_listed_only_for_its_city_and_opens_whatsapp(): void
    {
        $prizren = City::where('name', 'Prizren')->firstOrFail();
        $admin = $this->superAdmin();
        $pitch = ['format' => 'pitch', 'advertiser' => 'Arena Prizren', 'whatsapp' => '044 123 456', 'price_text' => 'nga 25 € në orë', 'area' => 'Ortakoll',
            'country_id' => $prizren->country_id, 'city_id' => $prizren->id, 'starts_on' => AvailabilityCalendar::today()->toDateString()];
        $this->actingAs($admin)->post('/admin/sponsors', [...$pitch, 'whatsapp' => 'abc', 'city_id' => ''])->assertSessionHasErrors(['whatsapp', 'city_id']);
        $this->actingAs($admin)->post('/admin/sponsors', $pitch)->assertSessionHasNoErrors();
        $ad = SponsorAd::sole();
        $this->assertSame(['pitch', 'https://wa.me/38344123456', 'Arena Prizren'], [$ad->format, $ad->link_url, $ad->headline]);
        $this->actingAs($admin)->get('/admin/sponsors')->assertInertia(fn (Assert $page) => $page->where('ads.0.whatsapp', '+38344123456'));
        auth()->logout();
        $this->flushSession();

        $this->get('/portiere/prizren')->assertInertia(fn (Assert $page) => $page->has('pitches', 1)->where('pitches.0.price', 'nga 25 € në orë')->where('sponsor', null));
        $this->get('/browse?city_id='.$prizren->id)->assertInertia(fn (Assert $page) => $page->has('pitches', 1)->where('sponsors', []));
        $this->get('/portiere/prishtine')->assertInertia(fn (Assert $page) => $page->where('pitches', []));
        $this->get('/browse')->assertInertia(fn (Assert $page) => $page->where('pitches', [])->where('sponsors', []));
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('sponsor', null));

        $profile = GoalkeeperProfile::firstOrFail();
        $profile->forceFill(['user_id' => User::factory()->create()->id, 'is_published' => true, 'city_id' => $prizren->id])->save();
        $this->get('/keepers/'.$profile->id)->assertInertia(fn (Assert $page) => $page->where('sponsor.id', $ad->id)->where('sponsor.format', 'pitch'));

        $response = $this->get("/ads/{$ad->id}/go?slot=pitches");
        $this->assertStringStartsWith('https://wa.me/38344123456?text=', $response->headers->get('Location'));
        $this->assertStringContainsString('Arena%20Prizren', $response->headers->get('Location'));
    }

    public function test_changing_a_pitch_into_an_ad_clears_what_only_a_pitch_has(): void
    {
        $ad = $this->ad(['format' => 'pitch', 'price_text' => '25 €', 'area' => 'Ortakoll', 'link_url' => 'https://wa.me/38344123456']);
        $this->actingAs($this->superAdmin())->post("/admin/sponsors/{$ad->id}", ['format' => 'ad', 'advertiser' => 'Arena', 'headline' => 'Ofertë', 'link_url' => 'https://example.com', 'placement' => 'home', 'starts_on' => AvailabilityCalendar::today()->toDateString()])->assertSessionHasNoErrors();
        $ad->refresh();
        $this->assertSame(['ad', null, null, 'home'], [$ad->format, $ad->price_text, $ad->area, $ad->placement]);
    }

    public function test_views_are_kept_per_place_and_a_made_up_place_is_ignored(): void
    {
        $ad = $this->ad();
        $this->post("/ads/{$ad->id}/seen?slot=rankings")->assertNoContent();
        $this->flushSession();
        $this->post("/ads/{$ad->id}/seen?slot=made-up")->assertNoContent();
        $this->flushSession();
        $this->post("/ads/{$ad->id}/seen?slot=home")->assertNoContent();
        $this->assertEqualsCanonicalizing(['', 'home', 'rankings'], DB::table('sponsor_ad_stats')->pluck('slot')->all());
        $this->actingAs($this->superAdmin())->get('/admin/sponsors')->assertInertia(fn (Assert $page) => $page->where('ads.0.impressions', 3)->has('ads.0.slots', 3));
    }

    public function test_the_deals_list_shows_tagged_offers_ending_soonest_first_with_the_days_left(): void
    {
        $today = AvailabilityCalendar::today();
        $deal = fn (string $name, ?int $days, array $changes = []) => $this->ad(['advertiser' => $name, 'placement' => 'deals', 'badge' => '-15%',
            'ends_on' => $days === null ? null : $today->addDays($days)->toDateString(), ...$changes]);
        $deal('Later', 10);
        $deal('No end', null);
        $deal('Soon', 2);
        $deal('Today', 0);
        $deal('No tag', 5, ['badge' => null]);
        $deal('Paused', 5, ['is_active' => false]);
        $deal('Over', -1, ['starts_on' => $today->subDays(5)->toDateString()]);
        $deal('Not yet', 5, ['starts_on' => $today->addDay()->toDateString()]);
        $this->ad(['advertiser' => 'Home ad', 'placement' => 'home', 'badge' => '-10%']);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('deals.total', 4)
            ->where('deals.items', fn ($items) => collect($items)->pluck('advertiser')->all() === ['Today', 'Soon', 'Later', 'No end']
                && collect($items)->pluck('daysLeft')->all() === [0, 2, 10, null]
                && collect($items)->every(fn ($item) => $item['slot'] === 'deals' && str_contains($item['url'], 'slot=deals')))
            // An offer booked for the list never takes the home page's own sponsor slot.
            ->where('sponsor.advertiser', 'Home ad'));

        foreach (range(1, 3) as $n) {
            $deal("Extra {$n}", 20 + $n);
        }
        $this->get('/')->assertInertia(fn (Assert $page) => $page->has('deals.items', 5)->where('deals.total', 7));
        $this->get('/deals')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Deals')->has('deals', 7));
    }

    public function test_the_deals_page_filters_by_the_countries_that_have_offers(): void
    {
        $prizren = City::where('name', 'Prizren')->firstOrFail();
        $tirana = City::where('name', 'Tiranë')->firstOrFail();
        $this->ad(['advertiser' => 'Everywhere', 'placement' => 'deals', 'badge' => '-10%']);
        $this->ad(['advertiser' => 'Prizren shop', 'placement' => 'deals', 'badge' => '-20%', 'country_id' => $prizren->country_id, 'city_id' => $prizren->id]);
        $this->ad(['advertiser' => 'Tirana shop', 'placement' => 'deals', 'badge' => 'FALAS', 'country_id' => $tirana->country_id]);

        $this->get('/deals')->assertInertia(fn (Assert $page) => $page->has('deals', 3)->where('country', null)
            ->where('countries', fn ($countries) => collect($countries)->pluck('id')->sort()->values()->all() === collect([$prizren->country_id, $tirana->country_id])->sort()->values()->all())
            ->where('deals', fn ($deals) => collect($deals)->firstWhere('advertiser', 'Prizren shop')['place'] === 'Prizren'));
        $this->get("/deals?country={$prizren->country_id}")->assertInertia(fn (Assert $page) => $page->where('country', $prizren->country_id)
            ->where('deals', fn ($deals) => collect($deals)->pluck('advertiser')->sort()->values()->all() === ['Everywhere', 'Prizren shop']));
        // A country without offers of its own, or one that does not exist, shows everything.
        $this->get('/deals?country=999999')->assertInertia(fn (Assert $page) => $page->where('country', null)->has('deals', 3));
    }

    public function test_an_offer_for_the_deals_list_needs_its_discount_and_its_clicks_are_counted_there(): void
    {
        $admin = $this->superAdmin();
        $base = ['advertiser' => 'Sport Prizren', 'headline' => 'Doreza portieri', 'link_url' => 'https://example.com', 'placement' => 'deals', 'starts_on' => AvailabilityCalendar::today()->toDateString()];
        $this->actingAs($admin)->post('/admin/sponsors', $base)->assertSessionHasErrors('badge');
        $this->actingAs($admin)->post('/admin/sponsors', [...$base, 'badge' => '-15%'])->assertSessionHasNoErrors();
        $ad = SponsorAd::firstOrFail();
        $this->assertSame('deals', $ad->placement);

        auth()->logout();
        $this->get("/ads/{$ad->id}/go?slot=deals")->assertRedirect('https://example.com?utm_source=gjejportier&utm_medium=sponsored&utm_campaign=deals');
        $this->assertSame(['deals'], DB::table('sponsor_ad_stats')->where('clicks', 1)->pluck('slot')->all());
    }

    public function test_a_click_tells_the_advertiser_it_came_from_gjej_portier_and_from_which_placement(): void
    {
        $shop = $this->ad(['link_url' => 'https://example.com/offers?sort=new#top']);
        $this->get("/ads/{$shop->id}/go?slot=deals")
            ->assertRedirect('https://example.com/offers?sort=new&utm_source=gjejportier&utm_medium=sponsored&utm_campaign=deals#top');

        $tagged = $this->ad(['advertiser' => 'Tagged', 'link_url' => 'https://example.com/?utm_source=own']);
        $this->get("/ads/{$tagged->id}/go?slot=made-up")->assertRedirect('https://example.com/?utm_source=own');

        $plain = $this->ad(['advertiser' => 'Plain', 'link_url' => 'https://example.com']);
        $this->get("/ads/{$plain->id}/go?slot=made-up")->assertRedirect('https://example.com?utm_source=gjejportier&utm_medium=sponsored&utm_campaign=site');
    }
}
