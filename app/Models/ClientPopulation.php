<?php

namespace App\Models;

use App\Models\Concerns\HasSlug;
use Illuminate\Database\Eloquent\Model;

class ClientPopulation extends Model
{
    use HasSlug;

    protected $guarded = ['id'];
}
