<?php

namespace App\Models;

use App\Models\Concerns\HasRevisions;
use Illuminate\Database\Eloquent\Model;

class SeoLandingPage extends Model
{
    use HasRevisions;

    protected $guarded = ['id'];

    protected $casts = [
        'force_noindex' => 'boolean',
    ];

    /** @return list<string> */
    public function revisioned(): array
    {
        return ['heading', 'intro', 'seo_title', 'seo_description'];
    }
}
