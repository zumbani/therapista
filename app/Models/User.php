<?php

namespace App\Models;

use App\Enums\AccountType;
use App\Enums\Role;
use App\Models\Concerns\HasPersonalData;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'first_name', 'last_name', 'email', 'phone', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPersonalData, HasRoles, Notifiable, PasskeyAuthenticatable, SoftDeletes, TwoFactorAuthenticatable;

    protected $attributes = ['status' => 'active', 'account_type' => 'client'];

    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            if ($user->isDirty(['first_name', 'last_name']) && filled($user->first_name)) {
                $user->name = trim("{$user->first_name} {$user->last_name}");
            }
        });
    }

    protected $casts = [
        'email_verified_at' => 'datetime',
        'last_login_at' => 'datetime',
        'password' => 'hashed',
        'two_factor_confirmed_at' => 'datetime',
        'account_type' => AccountType::class,
        'name' => 'encrypted',
        'first_name' => 'encrypted',
        'last_name' => 'encrypted',
        'email' => 'encrypted',
        'phone' => 'encrypted',
    ];

    /** @return HasOne<Therapist, $this> */
    public function therapist(): HasOne
    {
        return $this->hasOne(Therapist::class);
    }

    /** @return HasMany<Booking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /** @return BelongsToMany<Therapist, $this> */
    public function favourites(): BelongsToMany
    {
        return $this->belongsToMany(Therapist::class, 'favourites')->withTimestamps();
    }

    /** @return BelongsToMany<Article, $this> */
    public function savedArticles(): BelongsToMany
    {
        return $this->belongsToMany(Article::class, 'article_bookmarks')->withTimestamps();
    }

    /** @return MorphMany<UserNotification, $this> */
    public function notifications(): MorphMany
    {
        return $this->morphMany(UserNotification::class, 'notifiable')->latest();
    }

    /** Reset tokens are stored under this value, so it is the fingerprint and not the address. */
    public function getEmailForPasswordReset(): string
    {
        return (string) $this->getAttribute('email_hash');
    }

    /** @return HasMany<NotificationPreference, $this> */
    public function notificationPreferences(): HasMany
    {
        return $this->hasMany(NotificationPreference::class);
    }

    public function isStaff(): bool
    {
        return $this->hasAnyRole(array_map(fn (Role $role) => $role->value, Role::staff()));
    }

    public function isSuspended(): bool
    {
        return $this->status === 'suspended';
    }

    public function wantsNotification(string $topic, string $channel = 'mail'): bool
    {
        $preference = $this->notificationPreferences->first(
            fn (NotificationPreference $row) => $row->topic === $topic && $row->channel === $channel,
        );

        // SMS costs money and reaches a personal phone, so it is opt-in.
        return $preference->enabled ?? $channel !== 'sms';
    }

    public function preferredLocale(): string
    {
        return 'en';
    }
}
