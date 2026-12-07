<?php

namespace App\Http\Controllers;

use App\Models\GoalkeeperMatch;
use App\Models\GoalkeeperProfile;
use App\Support\GoalkeeperMatches;
use App\Support\GoalkeeperPricing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** A goalkeeper's own "Got Booked" records. */
class GoalkeeperMatchController extends Controller
{
    public function store(Request $request, GoalkeeperProfile $keeper, GoalkeeperMatches $matches): RedirectResponse
    {
        Gate::authorize('update', $keeper);
        $data = $this->validated($request, $keeper);
        // A booking always starts as upcoming: the goalkeeper confirms it after playing.
        $match = $matches->save($keeper, fn () => new GoalkeeperMatch([...$data, 'status' => GoalkeeperMatch::UPCOMING]));

        return to_route('dashboard')->with('status', $match->needs_review ? __('Rezervimi pret miratimin e Gjej portier.') : __('Rezervimi u ruajt në kalendar.'));
    }

    public function update(Request $request, GoalkeeperProfile $keeper, GoalkeeperMatch $match, GoalkeeperMatches $matches): RedirectResponse
    {
        $this->authorizeMatch($keeper, $match);
        $data = $this->validated($request, $keeper, $match);
        $matches->save($keeper, fn () => $match->refresh()->fill($data));

        return to_route('dashboard')->with('status', __('Ndeshja u ruajt.'));
    }

    public function status(Request $request, GoalkeeperProfile $keeper, GoalkeeperMatch $match, GoalkeeperMatches $matches): RedirectResponse
    {
        $this->authorizeMatch($keeper, $match);
        $status = $request->validate(['status' => ['required', Rule::in(GoalkeeperMatch::STATUSES)]])['status'];
        $matches->save($keeper, fn () => $match->refresh()->fill(['status' => $status]));

        return to_route('dashboard')->with('status', __('Ndeshja u përditësua.'));
    }

    public function destroy(GoalkeeperProfile $keeper, GoalkeeperMatch $match, GoalkeeperMatches $matches): RedirectResponse
    {
        $this->authorizeMatch($keeper, $match);
        $matches->delete($keeper, $match);

        return to_route('dashboard')->with('status', __('Ndeshja u fshi.'));
    }

    private function authorizeMatch(GoalkeeperProfile $keeper, GoalkeeperMatch $match): void
    {
        Gate::authorize('update', $keeper);
        abort_unless($match->goalkeeper_profile_id === $keeper->id, 404);
    }

    private function validated(Request $request, GoalkeeperProfile $keeper, ?GoalkeeperMatch $match = null): array
    {
        // An older booking keeps its own date when only the pitch, price or notes change.
        $dates = [...GoalkeeperMatches::dates($keeper), ...($match ? [$match->played_on->toDateString()] : [])];
        $data = $request->validate([
            'played_on' => ['required', 'date_format:Y-m-d', Rule::in($dates)],
            'starts_at' => ['required', Rule::in([...GoalkeeperMatches::kickOffTimes(), ...($match ? [$match->time()] : [])])],
            'city_id' => ['required', 'integer', Rule::exists('cities', 'id')->where('country_id', $keeper->city?->country_id)],
            'venue' => ['nullable', 'string', 'max:120'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:10000', 'regex:/^\d+(\.\d{1,2})?$/'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'played_on.in' => __('Rezervimi shënohet vetëm për sot ose nesër.'),
        ], ['played_on' => __('data'), 'starts_at' => __('ora'), 'city_id' => __('qyteti'), 'venue' => __('fusha'), 'price' => __('çmimi'), 'notes' => __('shënimet')]);
        $price = $data['price'] ?? null;

        return [
            'played_on' => $data['played_on'], 'starts_at' => $data['starts_at'], 'city_id' => (int) $data['city_id'],
            'venue' => $data['venue'] ?? null, 'notes' => $data['notes'] ?? null,
            'price_cents' => $price === null ? null : GoalkeeperPricing::minorUnits((string) $price),
            'currency' => $price === null ? null : ($match?->currency ?? $keeper->currency),
        ];
    }
}
