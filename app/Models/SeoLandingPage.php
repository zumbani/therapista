<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SeoLandingPage extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'force_noindex' => 'boolean',
    ];
}
