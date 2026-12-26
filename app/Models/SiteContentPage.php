<?php

namespace App\Models;

use App\Models\Concerns\HasRevisions;
use Illuminate\Database\Eloquent\Model;

/** An administrator's wording for one public page. App\Services\SiteContent reads and writes it. */
class SiteContentPage extends Model
{
    use HasRevisions;

    protected $table = 'site_contents';

    protected $guarded = ['id'];

    protected $casts = [
        'published' => 'array',
        'draft' => 'array',
    ];

    /** @return list<string> */
    public function revisioned(): array
    {
        return ['published'];
    }
}
