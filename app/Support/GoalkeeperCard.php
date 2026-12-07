<?php

namespace App\Support;

use App\Models\GoalkeeperMatch;
use App\Models\GoalkeeperProfile;
use Illuminate\Support\Facades\Cache;

/**
 * The collectible player card. Goalkeepers rate themselves within a shared points budget, so nobody can be great at
 * everything, and those numbers never decide the card's design: the tier is earned with verification and matches.
 */
class GoalkeeperCard
{
    /** Attribute => weight in the overall rating, in percent. The page shows the same formula. */
    public const WEIGHTS = ['div' => 20, 'han' => 20, 'kic' => 10, 'ref' => 25, 'spd' => 5, 'pos' => 20];

    public const MIN = 40;

    public const MAX = 90;

    /** An average of 80 over the six attributes. */
    public const BUDGET = 480;

    public const SILVER_MATCHES = 5;

    public const GOLD_MATCHES = 10;

    public const ELITE_MATCHES = 30;

    public function __construct(private GoalkeeperRankings $rankings) {}

    public function for(GoalkeeperProfile $profile): array
    {
        $face = $this->face($profile);
        $rank = $face['matches'] > 0
            ? $this->rankings->ranked('top', null, (int) $profile->city->country_id)->search(fn (array $row) => $row['id'] === $profile->id) : false;

        return [...$face, 'rank' => $rank === false ? null : $rank + 1, 'inSearch' => (bool) $profile->card_in_search];
    }

    /** What search shows instead of the photo, only when the goalkeeper chose it. */
    public function forSearch(GoalkeeperProfile $profile): ?array
    {
        return $profile->card_in_search ? $this->face($profile) : null;
    }

    private function face(GoalkeeperProfile $profile): array
    {
        $completed = (int) ($profile->getAttributes()['completed_matches_count']
            ?? $profile->matches()->where('status', GoalkeeperMatch::COMPLETED)->count());
        $verified = $profile->verified_at !== null;

        return [
            'stats' => $profile->card_stats, 'overall' => self::overall($profile->card_stats),
            'tier' => $this->isGoalkeeperOfTheMonth($profile) ? 'special' : self::tier($verified, $completed),
            'verified' => $verified, 'matches' => $completed,
            'countryCode' => $profile->city->country->code,
        ];
    }

    public static function tier(bool $verified, int $completed): string
    {
        return match (true) {
            $verified && $completed >= self::ELITE_MATCHES => 'elite',
            $verified && $completed >= self::GOLD_MATCHES => 'gold',
            $verified || $completed >= self::SILVER_MATCHES => 'silver',
            default => 'bronze',
        };
    }

    /** @param  ?array<string, int>  $stats */
    public static function overall(?array $stats): ?int
    {
        return $stats === null ? null : (int) round(collect(self::WEIGHTS)->map(fn (int $weight, string $key) => $weight * $stats[$key])->sum() / 100);
    }

    public static function rules(): array
    {
        return ['weights' => self::WEIGHTS, 'min' => self::MIN, 'max' => self::MAX, 'budget' => self::BUDGET,
            'silver' => self::SILVER_MATCHES, 'gold' => self::GOLD_MATCHES, 'elite' => self::ELITE_MATCHES];
    }

    /** Last month's winner wears the special card for the whole month. */
    private function isGoalkeeperOfTheMonth(GoalkeeperProfile $profile): bool
    {
        $month = AvailabilityCalendar::today()->startOfMonth()->subMonth();
        $winner = Cache::memo()->remember('goalkeeper-of-the-month:'.$month->format('Y-m'), now()->addMinutes(10),
            fn () => $this->rankings->ranked('month', $month)->first()['id'] ?? 0);

        return $winner === $profile->id;
    }
}
