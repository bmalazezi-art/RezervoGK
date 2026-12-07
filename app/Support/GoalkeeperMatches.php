<?php

namespace App\Support;

use App\Models\GoalkeeperMatch;
use App\Models\GoalkeeperProfile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The rules for recorded matches, and the numbers shown on the dashboard and the public profile. */
class GoalkeeperMatches
{
    /** Two kick-offs closer than this overlap. */
    public const MATCH_MINUTES = 60;

    /** This many bookings a day are saved straight away; the next one waits for an admin, and more are refused. */
    public const FREE_PER_DAY = 2;

    public const MAX_PER_DAY = 3;

    /** Kick-off times are local. For countries with several time zones the earliest one is used, so nobody has to wait. */
    private const TIMEZONES = ['US' => 'America/New_York', 'CA' => 'America/Toronto', 'AU' => 'Australia/Sydney'];

    public static function now(GoalkeeperProfile $profile): CarbonImmutable
    {
        return CarbonImmutable::now(self::TIMEZONES[$profile->city?->country?->code] ?? config('marketplace.timezone'));
    }

    /**
     * Bookings are recorded when they happen, never afterwards: only today and tomorrow are possible.
     *
     * @return array{0: string, 1: string}
     */
    public static function dates(GoalkeeperProfile $profile): array
    {
        $today = self::now($profile);

        return [$today->toDateString(), $today->addDay()->toDateString()];
    }

    /** @return list<string> Full hours from 12:00 to 23:00. */
    public static function kickOffTimes(): array
    {
        return array_map(fn (int $hour) => $hour.':00', range(12, 23));
    }

    public static function hasStarted(GoalkeeperProfile $profile, GoalkeeperMatch $match): bool
    {
        return $match->played_on->toDateString().' '.$match->time() <= self::now($profile)->format('Y-m-d H:i');
    }

    /**
     * Checks and saves a match while the profile row is locked, so two quick taps cannot record it twice.
     *
     * @param  callable(GoalkeeperProfile): GoalkeeperMatch  $prepare
     */
    public function save(GoalkeeperProfile $keeper, callable $prepare): GoalkeeperMatch
    {
        return DB::transaction(function () use ($keeper, $prepare) {
            $profile = GoalkeeperProfile::whereKey($keeper->id)->lockForUpdate()->firstOrFail();
            $match = $prepare($profile);
            $reopened = $match->exists && $match->getOriginal('status') === GoalkeeperMatch::CANCELLED && $match->status !== GoalkeeperMatch::CANCELLED;
            $newDay = ! $match->exists || $reopened || $match->isDirty('played_on');
            if ($newDay && $match->status !== GoalkeeperMatch::CANCELLED && $match->played_on->toDateString() < self::dates($profile)[0]) {
                throw ValidationException::withMessages(['status' => __('Ndeshjet e ditëve të kaluara nuk mund të shtohen më.')]);
            }
            if ($match->status === GoalkeeperMatch::COMPLETED && ($match->needs_review || ! self::hasStarted($profile, $match))) {
                throw ValidationException::withMessages(['status' => $match->needs_review ? __('Ky rezervim pret miratimin e Gjej portier.')
                    : __('Ndeshja mund të shënohet si e përfunduar vetëm pasi të ketë filluar.')]);
            }
            if ($match->status !== GoalkeeperMatch::CANCELLED && ($newDay || $match->isDirty('starts_at'))) {
                $sameDay = $this->preventOverlap($profile, $match);
                if ($newDay) {
                    $match->needs_review = $sameDay >= self::FREE_PER_DAY;
                }
            }
            $days = array_unique([$match->getOriginal('played_on')?->toDateString(), $match->played_on->toDateString()]);
            $profile->matches()->save($match);
            $this->releaseWaiting($profile, array_filter($days));

            return $match->refresh();
        });
    }

    public function delete(GoalkeeperProfile $keeper, GoalkeeperMatch $match): void
    {
        DB::transaction(function () use ($keeper, $match) {
            $profile = GoalkeeperProfile::whereKey($keeper->id)->lockForUpdate()->firstOrFail();
            $match->delete();
            $this->releaseWaiting($profile, [$match->played_on->toDateString()]);
        });
    }

    /**
     * Once a day is back to the free number of bookings, nothing on it needs an admin any more.
     *
     * @param  array<int, string>  $days
     */
    private function releaseWaiting(GoalkeeperProfile $profile, array $days): void
    {
        foreach ($days as $day) {
            $active = $profile->matches()->where('status', '!=', GoalkeeperMatch::CANCELLED)->whereDate('played_on', $day);
            if ((clone $active)->count() <= self::FREE_PER_DAY) {
                $active->where('needs_review', true)->update(['needs_review' => false]);
            }
        }
    }

    /** A rejected booking is cancelled; opening it again goes through the same daily limit. */
    public function review(GoalkeeperMatch $match, bool $approve): void
    {
        DB::transaction(function () use ($match, $approve) {
            $waiting = GoalkeeperMatch::awaitingReview()->lockForUpdate()->findOrFail($match->id);
            $waiting->needs_review = false;
            $waiting->status = $approve ? $waiting->status : GoalkeeperMatch::CANCELLED;
            $waiting->save();
        });
    }

    /** @return int How many other bookings the goalkeeper has on that day. */
    private function preventOverlap(GoalkeeperProfile $profile, GoalkeeperMatch $match): int
    {
        $date = $match->played_on;
        $nearby = $profile->matches()->where('status', '!=', GoalkeeperMatch::CANCELLED)
            ->when($match->exists, fn ($query) => $query->whereKeyNot($match->id))
            ->whereBetween('played_on', [$date->subDay()->toDateString(), $date->addDay()->toDateString()])->get();
        $sameDay = $nearby->filter(fn (GoalkeeperMatch $other) => $other->played_on->toDateString() === $date->toDateString())->count();
        $kickOff = fn (GoalkeeperMatch $row) => CarbonImmutable::parse($row->played_on->toDateString().' '.$row->time(), 'UTC');
        if ($nearby->contains(fn (GoalkeeperMatch $other) => abs($kickOff($match)->diffInMinutes($kickOff($other))) < self::MATCH_MINUTES)) {
            throw ValidationException::withMessages(['starts_at' => __('Ke një ndeshje tjetër në të njëjtën kohë. Zgjidh orë tjetër ose anulo ndeshjen e parë.')]);
        }
        if ($sameDay >= self::MAX_PER_DAY) {
            throw ValidationException::withMessages(['played_on' => __('Mund të shënosh deri në :max ndeshje në ditë.', ['max' => self::MAX_PER_DAY])]);
        }

        return $sameDay;
    }

    /**
     * When the goalkeeper is already taken, for organisers: day, time and city, never the pitch. A match that has
     * ended is left out even before the goalkeeper confirms it.
     *
     * @return list<array{date: string, day: string, time: string, city: ?string}>
     */
    public static function bookedSlots(GoalkeeperProfile $profile): array
    {
        $today = AvailabilityCalendar::today();
        $endedBefore = self::now($profile)->subMinutes(self::MATCH_MINUTES)->format('Y-m-d H:i');

        return $profile->upcomingBookedMatches
            ->filter(fn (GoalkeeperMatch $match) => $match->played_on->toDateString().' '.$match->time() > $endedBefore)
            ->map(fn (GoalkeeperMatch $match) => [
                'date' => $match->played_on->toDateString(),
                'day' => match ($match->played_on->toDateString()) {
                    $today->toDateString() => 'today', $today->addDay()->toDateString() => 'tomorrow', default => 'date',
                },
                'time' => $match->time(), 'city' => $match->city?->name,
            ])->values()->all();
    }

    /** Only completed matches count. No pitch, price or notes: those stay private. */
    public function publicSummary(GoalkeeperProfile $profile): array
    {
        $completed = $profile->matches()->where('status', GoalkeeperMatch::COMPLETED);

        return [
            'completed' => (clone $completed)->count(),
            'recent' => $completed->with('city')->orderByDesc('played_on')->orderByDesc('starts_at')->limit(5)->get()
                ->map(fn (GoalkeeperMatch $match) => ['id' => $match->id, 'date' => $match->played_on->toDateString(), 'city' => $match->city?->name])->all(),
        ];
    }

    /** Everything the owner sees: all open matches, the latest finished ones, and the totals. */
    public function dashboard(GoalkeeperProfile $profile): array
    {
        $counts = $profile->matches()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $open = $profile->matches()->with('city')->where('status', GoalkeeperMatch::UPCOMING)->orderBy('played_on')->orderBy('starts_at')->get();
        $closed = $profile->matches()->with('city')->where('status', '!=', GoalkeeperMatch::UPCOMING)->orderByDesc('played_on')->orderByDesc('id')->limit(50)->get();

        return [
            'counts' => collect(GoalkeeperMatch::STATUSES)->mapWithKeys(fn ($status) => [$status => (int) ($counts[$status] ?? 0)])->all(),
            'items' => $open->concat($closed)->map(fn (GoalkeeperMatch $match) => [
                'id' => $match->id, 'status' => $match->status, 'needsReview' => $match->needs_review,
                'date' => $match->played_on->toDateString(), 'time' => $match->time(),
                'cityId' => $match->city_id, 'city' => $match->city?->name, 'venue' => $match->venue, 'notes' => $match->notes,
                'price' => $match->price_cents === null ? null : GoalkeeperPricing::amount($match->price_cents), 'currency' => $match->currency,
                'started' => self::hasStarted($profile, $match),
            ])->values()->all(),
            'today' => self::dates($profile)[0], 'tomorrow' => self::dates($profile)[1],
        ];
    }
}
