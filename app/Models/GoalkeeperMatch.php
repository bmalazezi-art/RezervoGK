<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A booking the goalkeeper recorded with "Got Booked". */
class GoalkeeperMatch extends Model
{
    public const UPCOMING = 'upcoming';

    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    public const STATUSES = [self::UPCOMING, self::COMPLETED, self::CANCELLED];

    protected $fillable = ['city_id', 'status', 'played_on', 'starts_at', 'venue', 'notes', 'price_cents', 'currency'];

    protected function casts(): array
    {
        return [
            'goalkeeper_profile_id' => 'integer', 'city_id' => 'integer', 'price_cents' => 'integer',
            'played_on' => 'immutable_date:Y-m-d', 'needs_review' => 'boolean',
        ];
    }

    /** Databases return "20:00:00"; everything else uses "20:00". */
    public function time(): string
    {
        return substr($this->starts_at, 0, 5);
    }

    public function scopeAwaitingReview(Builder $query): Builder
    {
        return $query->where('needs_review', true)->where('status', '!=', self::CANCELLED);
    }

    public function goalkeeperProfile(): BelongsTo
    {
        return $this->belongsTo(GoalkeeperProfile::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }
}
