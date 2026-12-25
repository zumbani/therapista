<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SeoLandingPage extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'force_noindex' => 'boolean',
        ];
    }
}
