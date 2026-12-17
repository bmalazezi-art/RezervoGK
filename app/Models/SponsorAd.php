<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SponsorAd extends Model
{
    /** 'browse' covers the search results and the city pages. 'deals' is the offers list, never part of 'all'. */
    public const PLACEMENTS = ['all', 'home', 'browse', 'profile', 'rankings', 'deals'];

    /** A pitch is listed for one city: under its goalkeepers, and on their profiles. */
    public const FORMATS = ['ad', 'pitch'];

    /** Where on the site a view or click happened, for the report to the business. */
    public const SLOTS = ['home', 'browse', 'pitches', 'profile', 'rankings', 'deals'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_on' => 'immutable_date', 'ends_on' => 'immutable_date', 'is_active' => 'boolean'];
    }

    /** Switched on and inside its dates on the given (marketplace) day. */
    public function scopeRunningOn(Builder $query, string $day): Builder
    {
        return $query->where('is_active', true)->whereDate('starts_on', '<=', $day)
            ->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $day));
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function stats(): HasMany
    {
        return $this->hasMany(SponsorAdStat::class);
    }
}
