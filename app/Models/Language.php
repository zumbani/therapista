<?php

namespace App\Models;

use App\Models\Concerns\HasSlug;
use Illuminate\Database\Eloquent\Model;

class Language extends Model
{
    use HasSlug;

    protected $guarded = ['id'];

    protected $casts = [
        'is_official' => 'boolean',
    ];
}
