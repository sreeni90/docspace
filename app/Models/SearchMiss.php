<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A daily count of a masked search query that found nothing. */
class SearchMiss extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['count' => 'integer', 'day_utc' => 'date:Y-m-d'];
    }
}
