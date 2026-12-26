<?php

namespace App\Models;

use App\Models\Concerns\HasPersonalData;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class AuditLog extends Model
{
    use HasPersonalData;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = [
        'changes' => 'encrypted:array',
        'summary' => 'encrypted',
        'ip_address' => 'encrypted',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /**
     * The administrator who was signed in as the user.
     *
     * @return BelongsTo<User, $this>
     */
    public function impersonator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'impersonator_id')->withTrashed();
    }

    public function who(): string
    {
        return $this->impersonator === null ? $this->user->name ?? 'System or visitor' : "{$this->impersonator->name}, signed in as {$this->user?->name}";
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
