<?php

namespace App\Models;

use App\Models\Concerns\HasSlug;
use Illuminate\Database\Eloquent\Model;

class CmsPage extends Model
{
    use HasSlug;

    protected $guarded = ['id'];

    protected $casts = [
        'is_published' => 'boolean',
        'is_system' => 'boolean',
    ];
}
