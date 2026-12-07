<?php

namespace App\Support;

use App\Models\GoalkeeperMatch;
use App\Models\GoalkeeperProfile;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Public leaderboards. Goalkeepers record their own bookings, so those numbers are checked against what the site
 * measures itself: a booking earns full points only while the profile also had enough WhatsApp or phone taps.
 * Bookings cannot be added afterwards, and only a few a week count. The page explains the same rules.
 */
class GoalkeeperRankings
{
    public const CATEGORIES = ['top', 'active', 'booked', 'month'];

    public const LIMIT = 10;

    public const BACKED_POINTS = 10;

    public const OTHER_POINTS = 4;

    public const VERIFIED_POINTS = 15;

    public const RECENT_POINTS = 10;

    public const WEEKLY_CAP = 5;

    private const CONTACT_WINDOW_DAYS = 30;

    /**
     * Every ranked goalkeeper for the period, best first. Only public profiles with a completed booking are ranked.
     *
     * @param  ?CarbonImmutable  $month  any day of the month to rank, or null for all time
     * @return Collection<int, array<string, mixed>>
     */
    public function ranked(string $category, ?CarbonImmutable $month = null, ?int $countryId = null, ?int $cityId = null): Collection
    {
        $profiles = GoalkeeperProfile::publiclyVisible()
            ->when($countryId, fn (Builder $query) => $query->whereHas('city', fn ($city) => $city->where('country_id', $countryId)))
            ->when($cityId, fn (Builder $query) => $query->servingCity($cityId));
        $between = $month ? [$month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()] : null;
        $played = DB::table('goalkeeper_matches')
            ->where('status', GoalkeeperMatch::COMPLETED)
            ->when($between, fn ($query) => $query->whereBetween('played_on', $between))
            ->whereIn('goalkeeper_profile_id', (clone $profiles)->select('goalkeeper_profiles.id'))
            ->get(['goalkeeper_profile_id', 'played_on'])->groupBy('goalkeeper_profile_id');
        if ($played->isEmpty()) {
            return collect();
        }

        $contacts = DB::table('goalkeeper_profile_analytics')->whereIn('event_type', ['whatsapp', 'phone'])
            ->whereIn('goalkeeper_profile_id', $played->keys())
            // Teams usually write some days before the match.
            ->when($month, fn ($query) => $query->whereBetween('event_date', [$month->startOfMonth()->subDays(self::CONTACT_WINDOW_DAYS)->toDateString(), $between[1]]))
            ->groupBy('goalkeeper_profile_id')->selectRaw('goalkeeper_profile_id, SUM(event_count) as total')->pluck('total', 'goalkeeper_profile_id');
        $recentFrom = AvailabilityCalendar::today()->subDays(30)->toDateString();

        $rows = GoalkeeperProfile::with('city.country')->findMany($played->keys())->map(function (GoalkeeperProfile $profile) use ($played, $contacts, $recentFrom, $month) {
            $dates = $played[$profile->id]->map(fn ($row) => substr((string) $row->played_on, 0, 10));
            $weeks = $dates->countBy(fn (string $date) => CarbonImmutable::parse($date)->format('o-W'));
            $bookings = $weeks->sum(fn (int $count) => min($count, self::WEEKLY_CAP));
            $backed = min($bookings, (int) ($contacts[$profile->id] ?? 0));

            return [
                'id' => $profile->id, 'name' => $profile->name, 'url' => $profile->publicPath(),
                'photo' => ProfilePhoto::url($profile->photo_path, $profile->photo_url),
                'city' => $profile->city->name, 'country' => $profile->city->country->name, 'countryId' => (int) $profile->city->country_id,
                'verified' => $profile->verified_at !== null,
                'bookings' => $bookings, 'activeWeeks' => $weeks->count(),
                'score' => $backed * self::BACKED_POINTS + ($bookings - $backed) * self::OTHER_POINTS
                    + ($profile->verified_at !== null ? self::VERIFIED_POINTS : 0)
                    // Equal for everyone in a monthly ranking, so last month's winner does not change as time passes.
                    + ($month || $dates->max() >= $recentFrom ? self::RECENT_POINTS : 0),
            ];
        });
        $order = match ($category) {
            'active' => [['activeWeeks', 'desc'], ['score', 'desc'], ['id', 'asc']],
            'booked' => [['bookings', 'desc'], ['score', 'desc'], ['id', 'asc']],
            default => [['score', 'desc'], ['bookings', 'desc'], ['id', 'asc']],
        };

        return $rows->toBase()->sortBy($order)->values();
    }

    /** @param  Collection<int, array<string, mixed>>  $rows */
    public static function top(Collection $rows): array
    {
        return $rows->take(self::LIMIT)->values()->map(fn (array $row, int $index) => ['position' => $index + 1] + $row)->all();
    }

    public static function rules(): array
    {
        return [
            'backed' => self::BACKED_POINTS, 'other' => self::OTHER_POINTS, 'verified' => self::VERIFIED_POINTS,
            'recent' => self::RECENT_POINTS, 'weeklyCap' => self::WEEKLY_CAP,
        ];
    }
}
