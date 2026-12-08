<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\GoalkeeperProfile;
use App\Models\User;
use App\Support\AvailabilityCalendar;
use App\Support\GoalkeeperCard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GoalkeeperCardTest extends TestCase
{
    use RefreshDatabase;

    private const STATS = ['div' => 90, 'han' => 80, 'kic' => 60, 'ref' => 90, 'spd' => 50, 'pos' => 70];

    private function keeper(): GoalkeeperProfile
    {
        $name = 'Card '.(GoalkeeperProfile::count() + 1);

        return User::factory()->create()->goalkeeperProfile()->create([
            'name' => $name, 'slug' => str($name)->slug(), 'city_id' => City::where('name', 'Prizren')->value('id'), 'bio' => 'Bio.',
            'price_cents' => 1000, 'currency' => 'EUR', 'photo_url' => '/keeper-placeholder.svg', 'languages' => ['Shqip'],
        ])->fresh();
    }

    public function test_owner_saves_attributes_within_the_budget_and_others_cannot(): void
    {
        $this->withoutVite();
        $keeper = $this->keeper();
        $url = "/keepers/{$keeper->id}/card";
        // Nothing is made up: a new goalkeeper has no attributes and no rating.
        $this->get($keeper->publicPath())->assertInertia(fn (Assert $page) => $page->where('card.stats', null)->where('card.overall', null)
            ->where('card.tier', 'bronze')->where('card.rank', null)->where('card.countryCode', 'XK'));
        $this->put($url, self::STATS)->assertRedirect('/login');
        $this->actingAs($this->keeper()->user)->put($url, self::STATS)->assertForbidden();

        $this->actingAs($keeper->user)->put($url, [...self::STATS, 'ref' => 91])->assertSessionHasErrors('ref');
        $this->put($url, [...self::STATS, 'spd' => 39])->assertSessionHasErrors('spd');
        $this->put($url, array_fill_keys(array_keys(self::STATS), 81))->assertSessionHasErrors('budget');
        $this->assertNull($keeper->fresh()->card_stats);
        $this->put($url, [...self::STATS, 'tier' => 'elite'])->assertSessionHasNoErrors()->assertRedirect('/dashboard');
        $this->get($keeper->publicPath())->assertInertia(fn (Assert $page) => $page->where('card.stats', self::STATS)->where('card.overall', 79)->where('card.tier', 'bronze'));
        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('card.overall', 79)->where('cardRules.budget', 480));
        $this->assertSame(100, array_sum(GoalkeeperCard::WEIGHTS));
    }

    public function test_search_and_the_home_page_show_the_photo_never_the_card(): void
    {
        $this->withoutVite();
        // Some goalkeepers chose the card for search while that was possible.
        $this->keeper()->forceFill(['card_in_search' => true])->save();
        foreach (['/', '/browse'] as $url) {
            $this->get($url)->assertInertia(fn (Assert $page) => $page->has('keepers.0.photo')->missing('keepers.0.searchCard'));
        }
    }

    public function test_the_card_design_is_earned_with_verification_matches_and_the_monthly_ranking(): void
    {
        $this->withoutVite();
        foreach ([[false, 0, 'bronze'], [true, 0, 'silver'], [false, 5, 'silver'], [false, 99, 'silver'], [true, 10, 'gold'], [true, 30, 'elite']] as [$verified, $matches, $tier]) {
            $this->assertSame($tier, GoalkeeperCard::tier($verified, $matches));
        }
        $winner = $this->keeper();
        $winner->matches()->create(['status' => 'completed', 'played_on' => AvailabilityCalendar::today()->startOfMonth()->subDays(3)->toDateString(), 'starts_at' => '20:00', 'city_id' => $winner->city_id]);
        $this->get($winner->publicPath())->assertInertia(fn (Assert $page) => $page->where('card.tier', 'special')->where('card.rank', 1)->where('card.matches', 1));
        $this->get($this->keeper()->publicPath())->assertInertia(fn (Assert $page) => $page->where('card.tier', 'bronze'));
    }
}
