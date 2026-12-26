<?php

namespace App\Models;

use App\Enums\ConsultationMode;
use App\Enums\EnquiryStatus;
use App\Models\Concerns\HasPersonalData;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Enquiry extends Model
{
    use HasPersonalData, SoftDeletes;

    protected $guarded = ['id'];

    protected $casts = [
        'status' => EnquiryStatus::class,
        'preferred_mode' => ConsultationMode::class,
        'message' => 'encrypted',
        'is_spam' => 'boolean',
        'consented_at' => 'datetime',
        'read_at' => 'datetime',
        'name' => 'encrypted',
        'email' => 'encrypted',
        'phone' => 'encrypted',
    ];

    /** @return BelongsTo<Therapist, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(Therapist::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<PracticeLocation, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(PracticeLocation::class, 'practice_location_id');
    }

    /** @return HasMany<EnquiryNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(EnquiryNote::class)->latest();
    }

    /** @return HasMany<EnquiryStatusHistory, $this> */
    public function history(): HasMany
    {
        return $this->hasMany(EnquiryStatusHistory::class);
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }
}
