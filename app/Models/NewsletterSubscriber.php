<?php

namespace App\Models;

use App\Models\Concerns\HasPersonalData;
use Illuminate\Database\Eloquent\Model;

class NewsletterSubscriber extends Model
{
    use HasPersonalData;

    protected $guarded = ['id'];

    protected $casts = [
        'consented_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'unsubscribed_at' => 'datetime',
        'email' => 'encrypted',
    ];
}
