<?php

namespace App\Models;

use App\Models\Concerns\HasPersonalData;
use Illuminate\Database\Eloquent\Model;

class ContactMessage extends Model
{
    use HasPersonalData;

    protected $guarded = ['id'];

    protected $casts = [
        'name' => 'encrypted',
        'email' => 'encrypted',
        'subject' => 'encrypted',
        'message' => 'encrypted',
    ];
}
