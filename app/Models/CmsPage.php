<?php

namespace App\Models;

use App\Models\Concerns\HasRevisions;
use App\Models\Concerns\HasSlug;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CmsPage extends Model
{
    use HasRevisions, HasSlug;

    protected $guarded = ['id'];

    protected $casts = [
        'is_published' => 'boolean',
        'is_system' => 'boolean',
        'published_at' => 'datetime',
    ];

    /** @return list<string> */
    public function revisioned(): array
    {
        return ['title', 'body', 'image_path', 'seo_title', 'seo_description'];
    }

    /** @param Builder<CmsPage> $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('is_published', true)->where(fn (Builder $q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    public function isLive(): bool
    {
        return $this->is_published && ($this->published_at === null || $this->published_at->isPast());
    }
}
