<?php

namespace App\Http\Controllers;

use App\Models\GoalkeeperMatch;
use App\Models\GoalkeeperProfile;
use App\Support\GoalkeeperMatches;
use App\Support\ProfilePhoto;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * How goalkeepers use "Got Booked", and the third booking of a day, which waits here: until it is approved nobody
 * else sees it and it counts nowhere.
 */
class AdminMatchesController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim($request->validate(['search' => ['nullable', 'string', 'max:100']])['search'] ?? '');
        $matches = GoalkeeperMatch::awaitingReview()->with(['city', 'goalkeeperProfile.city'])->orderBy('played_on')->orderBy('starts_at')->limit(100)->get();

        return Inertia::render('AdminMatches', [...$this->usage($search), 'search' => $search, 'matches' => $matches->map(fn (GoalkeeperMatch $match) => [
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

    /** Cancelled bookings count as use of the button; deleted ones are gone and cannot be counted. */
    private function usage(string $search): array
    {
        $today = CarbonImmutable::now(config('marketplace.timezone'))->startOfDay();
        $week = $today->subDays(6)->utc();
        $local = fn ($time) => CarbonImmutable::parse($time, 'UTC')->setTimezone($today->timezone);
        $unconfirmed = fn ($query) => $query->where('status', GoalkeeperMatch::UPCOMING)->where('played_on', '<', $today->toDateString());
        $recorded = GoalkeeperMatch::where('created_at', '>=', $today->subDays(13)->utc())->toBase()->pluck('created_at')
            ->countBy(fn ($time) => $local($time)->toDateString());
        $days = collect(range(0, 13))->map(fn (int $back) => $today->subDays($back)->toDateString())
            ->map(fn (string $date) => ['date' => $date, 'count' => $recorded->get($date, 0)]);

        return [
            'totals' => [
                'today' => $days[0]['count'], 'week' => $days->take(7)->sum('count'), 'recorded' => GoalkeeperMatch::count(),
                'played' => GoalkeeperMatch::where('status', GoalkeeperMatch::COMPLETED)->count(),
                'keepers' => GoalkeeperMatch::distinct()->count('goalkeeper_profile_id'), 'allKeepers' => GoalkeeperProfile::count(),
            ],
            'days' => $days,
            'keepers' => GoalkeeperProfile::has('matches')->with('city')
                ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
                ->withCount([
                    'matches', 'matches as week_count' => fn ($query) => $query->where('created_at', '>=', $week),
                    'matches as played_count' => fn ($query) => $query->where('status', GoalkeeperMatch::COMPLETED),
                    'matches as upcoming_count' => fn ($query) => $query->where('status', GoalkeeperMatch::UPCOMING)->where('played_on', '>=', $today->toDateString()),
                    'matches as unconfirmed_count' => $unconfirmed,
                    'matches as cancelled_count' => fn ($query) => $query->where('status', GoalkeeperMatch::CANCELLED),
                ])->withMax('matches as last_recorded_at', 'created_at')
                ->orderByDesc('matches_count')->orderBy('name')->orderBy('id')->paginate(25)->withQueryString()
                ->through(fn (GoalkeeperProfile $profile) => [
                    'id' => $profile->id, 'name' => $profile->name, 'city' => $profile->city?->name, 'recorded' => $profile->matches_count, 'week' => $profile->week_count,
                    'played' => $profile->played_count, 'upcoming' => $profile->upcoming_count, 'unconfirmed' => $profile->unconfirmed_count,
                    'cancelled' => $profile->cancelled_count, 'last' => $local($profile->last_recorded_at)->toDateString(),
                ]),
            'recent' => GoalkeeperMatch::with(['city', 'goalkeeperProfile:id,name'])->latest()->latest('id')->limit(20)->get()->map(fn (GoalkeeperMatch $match) => [
                'id' => $match->id, 'keeperId' => $match->goalkeeper_profile_id, 'keeper' => $match->goalkeeperProfile->name, 'city' => $match->city?->name,
                'date' => $match->played_on->toDateString(), 'time' => $match->time(), 'recordedOn' => $local($match->created_at)->toDateString(), 'recordedAt' => $local($match->created_at)->format('H:i'),
                'status' => match (true) {
                    $match->status === GoalkeeperMatch::UPCOMING && $match->needs_review => 'review',
                    $match->status === GoalkeeperMatch::UPCOMING && $match->played_on->toDateString() < $today->toDateString() => 'unconfirmed',
                    default => $match->status,
                },
            ]),
        ];
    }

    public function review(Request $request, GoalkeeperMatch $match, GoalkeeperMatches $matches): RedirectResponse
    {
        $decision = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])]])['decision'];
        $matches->review($match, $decision === 'approve');

        return to_route('admin.matches')->with('status', $decision === 'approve' ? __('Rezervimi u miratua.') : __('Rezervimi u refuzua.'));
    }
}
