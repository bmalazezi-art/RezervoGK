<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SponsorAdStat extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['stat_date' => 'immutable_date'];
    }
}
