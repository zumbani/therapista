<?php

namespace App\Models;

use App\Models\Concerns\HasPersonalData;
use Illuminate\Notifications\DatabaseNotification;

/** A dashboard notification. The text can name a client, so it is encrypted. */
class UserNotification extends DatabaseNotification
{
    use HasPersonalData;

    /** @var array<string, string> */
    protected $casts = [
        'data' => 'encrypted:array',
        'read_at' => 'datetime',
    ];
}
