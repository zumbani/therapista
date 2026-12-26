<?php

namespace App\Models;

use App\Models\Concerns\HasPersonalData;
use Illuminate\Database\Eloquent\Model;

class ConsentRecord extends Model
{
    use HasPersonalData;

    protected $guarded = ['id'];

    protected $casts = [
        'granted' => 'boolean',
        'email' => 'encrypted',
        'ip_address' => 'encrypted',
    ];
}
