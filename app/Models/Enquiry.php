<?php

namespace App\Models;

use App\Enums\ConsultationMode;
use App\Enums\EnquiryStatus;
use App\Models\Concerns\HasPersonalData;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\URL;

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
        'therapist_unread' => 'boolean',
        'client_unread' => 'boolean',
        'last_message_at' => 'datetime',
        'name' => 'encrypted',
        'email' => 'encrypted',
        'phone' => 'encrypted',
    ];

    protected static function booted(): void
    {
        static::creating(fn (Enquiry $enquiry) => $enquiry->last_message_at ??= now());
    }

    /** @return BelongsTo<Therapist, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(Therapist::class)->withTrashed();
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

    /** @return HasMany<EnquiryMessage, $this> The replies, oldest first. */
    public function messages(): HasMany
    {
        return $this->hasMany(EnquiryMessage::class)->oldest('id');
    }

    /** @return HasOne<EnquiryMessage, $this> */
    public function latestReply(): HasOne
    {
        return $this->hasOne(EnquiryMessage::class)->latestOfMany();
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

    /**
     * Sent from this account, or as a guest with its confirmed email address.
     *
     * @param  Builder<Enquiry>  $query
     */
    public function scopeForClient(Builder $query, User $user): void
    {
        $query->where(function (Builder $own) use ($user): void {
            $own->where('user_id', $user->id);

            if ($user->hasVerifiedEmail()) {
                $own->orWhere(fn (Builder $guest) => $guest->whereNull('user_id')->where('email', $user->email));
            }
        });
    }

    /**
     * With what a row in an inbox shows, latest message first.
     *
     * @param  Builder<Enquiry>  $query
     */
    public function scopeForInbox(Builder $query): void
    {
        $query->with('latestReply')->withCount('messages')->latest('last_message_at')->latest('id');
    }

    /** Where the client reads and answers. Without an account, the signed link opens it. */
    public function clientUrl(): string
    {
        return $this->user_id !== null
            ? route('client.enquiries.show', $this)
            : URL::temporarySignedRoute('enquiries.guest', now()->addDays(60), ['enquiry' => $this->uuid]);
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }
}
