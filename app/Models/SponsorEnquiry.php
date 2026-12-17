<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SponsorEnquiry extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['contact_consent_at' => 'immutable_datetime', 'handled_at' => 'immutable_datetime'];
    }
}
