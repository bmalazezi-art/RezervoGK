<?php

namespace Tests\Feature;

use App\Models\CountryInterestRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CountryInterestTest extends TestCase
{
    use RefreshDatabase;

    public function test_visitor_must_leave_a_contact_so_we_can_follow_up(): void
    {
        $this->from('/')->post('/country-interest', ['country' => 'Zvicër', 'city' => 'Zürich', 'role' => 'organizer'])
            ->assertRedirect('/')->assertSessionHasErrors(['contact', 'consent']);
        $this->assertDatabaseCount('country_interest_requests', 0);

        $this->from('/')->post('/country-interest', ['country' => '  zvicër ', 'city' => 'zürich', 'role' => 'organizer', 'contact' => ' +41 79 123 45 67 ', 'consent' => true])
            ->assertRedirect('/')->assertSessionHasNoErrors();
        $row = CountryInterestRequest::sole();
        $this->assertSame(['Zvicër', 'Zürich', 'organizer', '+41 79 123 45 67'], [$row->country, $row->city, $row->role, $row->contact]);
        $this->assertNotNull($row->contact_consent_at);
    }

    public function test_a_contact_is_only_stored_with_consent(): void
    {
        $this->post('/country-interest', ['country' => 'Gjermani', 'city' => 'Stuttgart', 'role' => 'goalkeeper', 'contact' => 'keeper@example.test'])
            ->assertSessionHasErrors('consent');
        $this->assertDatabaseCount('country_interest_requests', 0);

        $this->post('/country-interest', ['country' => 'Gjermani', 'city' => 'Stuttgart', 'role' => 'goalkeeper', 'contact' => 'keeper@example.test', 'consent' => true])
            ->assertSessionHasNoErrors();
        $row = CountryInterestRequest::sole();
        $this->assertSame('keeper@example.test', $row->contact);
        $this->assertNotNull($row->contact_consent_at);
    }

    public function test_invalid_input_and_bots_are_not_stored(): void
    {
        $this->post('/country-interest', ['country' => 'X', 'city' => '', 'role' => 'coach'])
            ->assertSessionHasErrors(['country', 'city', 'role']);
        $this->post('/country-interest', ['country' => 'Zvicër', 'city' => 'Bern', 'role' => 'organizer', 'contact' => 'bot@spam.test', 'consent' => true, 'website' => 'http://spam.test'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('country_interest_requests', 0);
    }

    public function test_requests_are_rate_limited(): void
    {
        foreach (range(1, 5) as $i) {
            $this->post('/country-interest', ['country' => 'Zvicër', 'city' => 'Bern', 'role' => 'organizer', 'contact' => "fan{$i}@example.test", 'consent' => true])->assertRedirect();
        }
        $this->post('/country-interest', ['country' => 'Zvicër', 'city' => 'Bern', 'role' => 'organizer', 'contact' => 'fan6@example.test', 'consent' => true])->assertStatus(429);
    }

    public function test_admin_sees_interest_grouped_by_city_and_can_delete_a_request(): void
    {
        foreach ([['Zvicër', 'Zürich', 'organizer'], ['Zvicër', 'Zürich', 'organizer'], ['Zvicër', 'Zürich', 'goalkeeper'], ['Gjermani', 'Stuttgart', 'organizer']] as [$country, $city, $role]) {
            CountryInterestRequest::create(compact('country', 'city', 'role'));
        }
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->get('/admin/country-interest')->assertInertia(fn (Assert $page) => $page
            ->component('AdminCountryInterest')->where('total', 4)
            ->where('groups.0.city', 'Zürich')->where('groups.0.organizers', 2)->where('groups.0.goalkeepers', 1)
            ->where('countries.0.country', 'Zvicër')->has('recent', 4));

        $id = CountryInterestRequest::where('city', 'Stuttgart')->value('id');
        $this->actingAs($admin)->delete("/admin/country-interest/{$id}")->assertRedirect();
        $this->assertDatabaseMissing('country_interest_requests', ['id' => $id]);
    }

    public function test_non_admins_cannot_see_or_delete_requests(): void
    {
        $row = CountryInterestRequest::create(['country' => 'Zvicër', 'city' => 'Bern', 'role' => 'organizer']);
        $this->get('/admin/country-interest')->assertRedirect();
        $user = User::factory()->create();
        $this->actingAs($user)->get('/admin/country-interest')->assertForbidden();
        $this->actingAs($user)->delete("/admin/country-interest/{$row->id}")->assertForbidden();
        $this->assertDatabaseHas('country_interest_requests', ['id' => $row->id]);
    }
}
