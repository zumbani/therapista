<?php

namespace App\Models;

use App\Models\Concerns\HasSlug;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Groundwork for the future Practice package. Not reachable from any screen yet.
 */
class Practice extends Model
{
    use HasSlug, SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    /** @return HasMany<PracticeMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(PracticeMember::class);
    }

    /** @return HasMany<Therapist, $this> */
    public function therapists(): HasMany
    {
        return $this->hasMany(Therapist::class);
    }
}
