<?php

namespace App\Http\Controllers;

use App\Models\GoalkeeperMatch;
use App\Support\GoalkeeperMatches;
use App\Support\ProfilePhoto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** A goalkeeper's third booking on one day waits here; until it is approved nobody else sees it and it counts nowhere. */
class AdminMatchesController extends Controller
{
    public function index(): Response
    {
        $matches = GoalkeeperMatch::awaitingReview()->with(['city', 'goalkeeperProfile.city'])->orderBy('played_on')->orderBy('starts_at')->limit(100)->get();

        return Inertia::render('AdminMatches', ['matches' => $matches->map(fn (GoalkeeperMatch $match) => [
            'id' => $match->id, 'date' => $match->played_on->toDateString(), 'time' => $match->time(), 'city' => $match->city?->name, 'venue' => $match->venue,
            'keeper' => [
                'id' => $match->goalkeeper_profile_id, 'name' => $match->goalkeeperProfile->name, 'city' => $match->goalkeeperProfile->city?->name,
                'photo' => ProfilePhoto::url($match->goalkeeperProfile->photo_path, $match->goalkeeperProfile->photo_url),
            ],
            // Helps to judge the booking: the other matches that day, and how often teams tapped WhatsApp or phone lately.
            'sameDay' => $match->goalkeeperProfile->matches()->with('city')->whereKeyNot($match->id)->where('status', '!=', GoalkeeperMatch::CANCELLED)
                ->whereDate('played_on', $match->played_on->toDateString())->orderBy('starts_at')->get()
                ->map(fn (GoalkeeperMatch $other) => $other->time().' '.$other->city?->name)->all(),
            'contacts' => (int) DB::table('goalkeeper_profile_analytics')->where('goalkeeper_profile_id', $match->goalkeeper_profile_id)
                ->whereIn('event_type', ['whatsapp', 'phone'])->where('event_date', '>=', $match->played_on->subDays(7)->toDateString())->sum('event_count'),
        ])]);
    }

    public function review(Request $request, GoalkeeperMatch $match, GoalkeeperMatches $matches): RedirectResponse
    {
        $decision = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])]])['decision'];
        $matches->review($match, $decision === 'approve');

        return to_route('admin.matches')->with('status', $decision === 'approve' ? __('Rezervimi u miratua.') : __('Rezervimi u refuzua.'));
    }
}
