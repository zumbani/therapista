<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class LocationAlias extends Model
{
    protected $guarded = ['id'];

    /** @return MorphTo<Model, $this> */
    public function locatable(): MorphTo
    {
        return $this->morphTo();
    }
}
