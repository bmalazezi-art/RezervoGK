<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** "My country is not on Gjej portier yet": one visitor's request, used to decide which country opens next. */
class CountryInterestRequest extends Model
{
    public const ROLES = ['goalkeeper', 'organizer'];

    protected $fillable = ['country', 'city', 'role', 'contact', 'contact_consent_at', 'locale'];

    protected function casts(): array
    {
        return ['contact_consent_at' => 'datetime'];
    }
}
