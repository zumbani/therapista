<?php

namespace App\Models;

use App\Enums\ClientStatus;
use App\Enums\MedicalAidAcceptance;
use App\Enums\TherapistStatus;
use App\Enums\VerificationStatus;
use App\Models\Concerns\HasPersonalData;
use Database\Factories\TherapistFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Therapist extends Model
{
    /** @use HasFactory<TherapistFactory> */
    use HasFactory, HasPersonalData, SoftDeletes;

    protected $guarded = ['id'];

    protected $casts = [
        'show_telephone' => 'boolean',
        'show_whatsapp' => 'boolean',
        'client_status' => ClientStatus::class,
        'medical_aid_acceptance' => MedicalAidAcceptance::class,
        'medical_aid_updated_at' => 'datetime',
        'status' => TherapistStatus::class,
        'verification_status' => VerificationStatus::class,
        'verified_at' => 'datetime',
        'verification_expires_on' => 'date',
        'onboarding_completed_at' => 'datetime',
        'published_at' => 'datetime',
        'is_listed' => 'boolean',
        'offers_online' => 'boolean',
        'offers_in_person' => 'boolean',
        'can_book' => 'boolean',
        'next_available_at' => 'datetime',
        'listing_refreshed_at' => 'datetime',
        'telephone' => 'encrypted',
        'whatsapp' => 'encrypted',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** @return BelongsTo<Practice, $this> */
    public function practice(): BelongsTo
    {
        return $this->belongsTo(Practice::class);
    }

    /** @return BelongsToMany<Discipline, $this> */
    public function disciplines(): BelongsToMany
    {
        return $this->belongsToMany(Discipline::class, 'therapist_disciplines')->withPivot('is_primary')->withTimestamps();
    }

    /** @return BelongsToMany<Category, $this> */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'therapist_category')->withPivot('is_primary')->withTimestamps();
    }

    /** @return BelongsToMany<Language, $this> */
    public function languages(): BelongsToMany
    {
        return $this->belongsToMany(Language::class, 'therapist_languages');
    }

    /** @return BelongsToMany<ClientPopulation, $this> */
    public function populations(): BelongsToMany
    {
        return $this->belongsToMany(ClientPopulation::class, 'therapist_populations');
    }

    /** @return HasMany<ProfessionalRegistration, $this> */
    public function registrations(): HasMany
    {
        return $this->hasMany(ProfessionalRegistration::class);
    }

    /** @return HasMany<ProfessionalQualification, $this> */
    public function qualifications(): HasMany
    {
        return $this->hasMany(ProfessionalQualification::class)->orderBy('sort_order')->orderByDesc('year');
    }

    /** @return HasMany<ProfessionalMembership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(ProfessionalMembership::class);
    }

    /** @return HasMany<TherapistSocialLink, $this> */
    public function socialLinks(): HasMany
    {
        return $this->hasMany(TherapistSocialLink::class);
    }

    /** @return HasMany<PracticeLocation, $this> */
    public function locations(): HasMany
    {
        return $this->hasMany(PracticeLocation::class)->orderByDesc('is_primary')->orderBy('id');
    }

    /** @return HasMany<TherapistService, $this> */
    public function services(): HasMany
    {
        return $this->hasMany(TherapistService::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return HasMany<TherapistMedicalScheme, $this> */
    public function medicalSchemes(): HasMany
    {
        return $this->hasMany(TherapistMedicalScheme::class);
    }

    /** @return HasMany<TherapistVerification, $this> */
    public function verifications(): HasMany
    {
        return $this->hasMany(TherapistVerification::class);
    }

    /** @return HasMany<TherapistVerificationDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(TherapistVerificationDocument::class);
    }

    /** @return HasOne<Subscription, $this> */
    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class);
    }

    /** @return HasMany<SubscriptionPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** @return HasMany<EntitlementOverride, $this> */
    public function entitlementOverrides(): HasMany
    {
        return $this->hasMany(EntitlementOverride::class);
    }

    /** @return HasMany<Enquiry, $this> */
    public function enquiries(): HasMany
    {
        return $this->hasMany(Enquiry::class);
    }

    /** @return HasMany<Booking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /** @return HasOne<TherapistBookingSetting, $this> */
    public function bookingSettings(): HasOne
    {
        return $this->hasOne(TherapistBookingSetting::class);
    }

    /** @return HasMany<TherapistWorkingHour, $this> */
    public function workingHours(): HasMany
    {
        return $this->hasMany(TherapistWorkingHour::class);
    }

    /** @return HasMany<TherapistAvailabilityException, $this> */
    public function availabilityExceptions(): HasMany
    {
        return $this->hasMany(TherapistAvailabilityException::class);
    }

    /** @return HasMany<TherapistCalendarBlock, $this> */
    public function calendarBlocks(): HasMany
    {
        return $this->hasMany(TherapistCalendarBlock::class);
    }

    /** @return HasOne<CalendarIntegration, $this> */
    public function calendarIntegration(): HasOne
    {
        return $this->hasOne(CalendarIntegration::class);
    }

    /** @return HasMany<WaitingListEntry, $this> */
    public function waitingList(): HasMany
    {
        return $this->hasMany(WaitingListEntry::class);
    }

    /** @return HasMany<TherapistReview, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(TherapistReview::class);
    }

    /** @return HasMany<BlogPost, $this> */
    public function posts(): HasMany
    {
        return $this->hasMany(BlogPost::class);
    }

    /** @return HasMany<Article, $this> */
    public function articles(): HasMany
    {
        return $this->hasMany(Article::class);
    }

    /** @return HasOne<ArticleContributor, $this> */
    public function contributor(): HasOne
    {
        return $this->hasOne(ArticleContributor::class);
    }

    /** @return HasMany<ContributorRecognition, $this> */
    public function recognitions(): HasMany
    {
        return $this->hasMany(ContributorRecognition::class)->orderBy('id');
    }

    /** @return HasMany<TherapistDailyStat, $this> */
    public function dailyStats(): HasMany
    {
        return $this->hasMany(TherapistDailyStat::class);
    }

    /** @param Builder<Therapist> $query */
    public function scopeListed(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_listed'), true);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function isVerified(): bool
    {
        return $this->verification_status === VerificationStatus::Verified
            && ($this->verification_expires_on === null || ! $this->verification_expires_on->endOfDay()->isPast());
    }

    public function primaryDiscipline(): ?Discipline
    {
        return $this->disciplines->sortByDesc('pivot.is_primary')->first();
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? Storage::disk('public')->url($this->photo_path) : null;
    }

    public function coverUrl(): ?string
    {
        return $this->cover_path ? Storage::disk('public')->url($this->cover_path) : null;
    }

    public function profileUrl(): ?string
    {
        return $this->slug ? route('therapists.show', $this->slug) : null;
    }
}
