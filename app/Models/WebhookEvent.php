<?php

namespace App\Models;

use App\Models\Concerns\HasPersonalData;
use Illuminate\Database\Eloquent\Model;

class WebhookEvent extends Model
{
    use HasPersonalData;

    protected $guarded = ['id'];

    protected $casts = [
        'payload' => 'encrypted:array',
        'processed_at' => 'datetime',
    ];
}
