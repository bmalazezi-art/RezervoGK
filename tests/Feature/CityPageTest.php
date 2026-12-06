<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\GoalkeeperProfile;
use App\Models\User;
use Database\Seeders\GoalkeeperDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CityPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(GoalkeeperDemoSeeder::class);
    }

    public function test_a_city_page_lists_the_goalkeepers_who_play_there_including_extra_cities(): void
    {
        $prizren = City::where('name', 'Prizren')->firstOrFail();
        $gjilan = City::where('name', 'Gjilan')->firstOrFail();
        $profile = User::factory()->create()->goalkeeperProfile()->create([
            'name' => 'Gjilan Keeper', 'slug' => 'gjilan-keeper', 'city_id' => $gjilan->id, 'bio' => 'Also plays in Prizren.',
            'price_cents' => 1000, 'currency' => 'EUR', 'photo_url' => '/keeper-placeholder.svg', 'languages' => ['Shqip'],
        ]);
        $profile->contact()->create(['phone' => '+38344123456', 'whatsapp' => '38344123456']);
        $profile->syncAdditionalCities([$prizren->id]);
        $expected = GoalkeeperProfile::publiclyVisible()->servingCity($prizren->id)->count();
        $this->assertTrue(GoalkeeperProfile::publiclyVisible()->servingCity($prizren->id)->whereKey($profile->id)->exists());

        $this->get('/portiere/prizren')->assertOk()
            ->assertSee('<title inertia>Portierë në Prizren, Kosovë | Gjej portier</title>', false)
            ->assertSee('<meta name="description" content="'.$expected.' portierë në Prizren, Kosovë.', false)
            ->assertSee('<link rel="canonical" href="'.rtrim(config('app.url'), '/').'/portiere/prizren">', false)
            ->assertInertia(fn (Assert $page) => $page->component('CityPage')
                ->where('city.name', 'Prizren')->where('city.country', 'Kosovë')->where('total', $expected)
                ->where('keepers', fn ($keepers) => collect($keepers)->contains('name', 'Gjilan Keeper'))
                ->where('nearby', fn ($nearby) => collect($nearby)->contains('slug', 'prishtine') && ! collect($nearby)->contains('slug', 'prizren')));
    }

    public function test_city_slugs_drop_accents_and_unknown_or_closed_cities_are_not_found(): void
    {
        $this->get('/portiere/stip')->assertOk()->assertInertia(fn (Assert $page) => $page->where('city.name', 'Štip'));
        $this->get('/portiere/salt-lake-city')->assertOk()->assertInertia(fn (Assert $page) => $page->where('city.country', 'SHBA')->where('total', 0));
        $this->get('/portiere/atlantis')->assertNotFound();
        $this->get('/portiere/Prizren')->assertNotFound();
    }

    public function test_the_city_index_groups_every_open_city_by_region(): void
    {
        $this->get('/portiere')->assertOk()->assertInertia(fn (Assert $page) => $page->component('CityIndex')
            ->where('countries.0.country', 'Kosovë')->where('countries.0.region', 'balkans')
            ->where('countries', fn ($countries) => collect($countries)->firstWhere('country', 'SHBA')['region'] === 'america'
                && collect($countries)->firstWhere('country', 'Australi')['region'] === 'oceania'
                && collect($countries)->sum(fn ($country) => count($country['cities'])) === 90));
    }

    public function test_the_sitemap_lists_city_pages_and_public_profiles(): void
    {
        $base = rtrim(config('app.url'), '/');
        $profile = User::factory()->create()->goalkeeperProfile()->create([
            'name' => 'Sitemap Keeper', 'slug' => 'sitemap-keeper', 'city_id' => City::where('name', 'Prishtinë')->value('id'), 'bio' => 'Bio.',
            'price_cents' => 1000, 'currency' => 'EUR', 'photo_url' => '/keeper-placeholder.svg', 'languages' => ['Shqip'],
        ]);
        $this->assertTrue(GoalkeeperProfile::publiclyVisible()->whereKey($profile->id)->exists());
        $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $response->assertSee("<loc>{$base}/portiere/prishtine</loc>", false)
            ->assertSee("<loc>{$base}/portiere/new-york</loc>", false)
            ->assertSee("<loc>{$base}{$profile->publicPath()}</loc>", false)
            ->assertDontSee('/dashboard', false);
    }
}
