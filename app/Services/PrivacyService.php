<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\TherapistStatus;
use App\Models\Booking;
use App\Models\ConsentRecord;
use App\Models\DataSubjectRequest;
use App\Models\Enquiry;
use App\Models\MediaFile;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use App\Models\WaitingListEntry;
use App\Services\Billing\SubscriptionService;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** POPIA rights: a copy of someone's data, erasure, and retention limits. */
class PrivacyService
{
    /** POPIA Regulations (2025): tell the person what was done within 30 days. */
    private const RESPONSE_DAYS = 30;

    public function __construct(
        private readonly NotificationCentre $notifications,
        private readonly SubscriptionService $subscriptions,
        private readonly TherapistListingService $listings,
        private readonly DocumentVault $documents,
        private readonly MediaLibrary $media,
        private readonly Settings $settings,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array<string, string|null> $data name, email, type and details, already validated */
    public function open(array $data, ?User $user): DataSubjectRequest
    {
        $request = DataSubjectRequest::create([
            ...$data,
            'reference' => 'PR-'.Str::upper(Str::random(8)),
            'user_id' => $user?->id,
            'due_on' => now()->addDays(self::RESPONSE_DAYS),
        ]);
        $this->notifications->dataRequestReceived($request);
        $this->audit->record('privacy.request_opened', $request, $request->type);

        return $request;
    }

    /** @return array<string, mixed> Everything held about a person, for an access request. */
    public function export(User $user): array
    {
        $therapist = $user->therapist?->load(['disciplines', 'registrations.authority', 'qualifications', 'memberships', 'categories', 'services.modes', 'locations', 'medicalSchemes.scheme', 'invoices', 'subscription.plan']);

        return [
            'exported_at' => now()->toIso8601String(),
            'account' => $user->only(['name', 'first_name', 'last_name', 'email', 'phone', 'created_at', 'last_login_at']),
            'bookings' => $user->bookings()->with('therapist:id,display_name')->get()->map(fn (Booking $booking) => [
                ...$booking->only(['reference', 'service_name', 'mode', 'starts_at', 'status', 'fee_cents', 'message', 'created_at']),
                'therapist' => $booking->therapist->display_name,
            ]),
            'enquiries' => Enquiry::where('user_id', $user->id)->orWhere('email', $user->email)->with('messages')->get()
                ->map(fn (Enquiry $enquiry) => [
                    ...$enquiry->only(['name', 'email', 'phone', 'message', 'status', 'created_at']),
                    'replies' => $enquiry->messages->map->only(['is_from_client', 'body', 'created_at']),
                ]),
            'favourites' => $user->favourites()->pluck('display_name'),
            'saved_articles' => $user->savedArticles()->pluck('title'),
            'articles' => $user->therapist?->articles()->get(['title', 'subtitle', 'excerpt', 'content', 'status', 'created_at', 'published_at']) ?? [],
            'consents' => ConsentRecord::where('user_id', $user->id)->orWhere('email', $user->email)->get(['purpose', 'document_version', 'granted', 'created_at']),
            'therapist_profile' => $therapist?->makeHidden(['id', 'user_id'])->toArray(),
        ];
    }

    /**
     * Erase a person. Booking and invoice rows stay, because therapists and tax
     * law need them, but lose what identifies the client.
     */
    public function erase(User $user): void
    {
        $therapist = $user->therapist;

        if ($therapist?->subscription?->grantsAccess()) {
            $this->subscriptions->end($therapist->subscription, SubscriptionStatus::Cancelled, 'account_erased');
        }

        DB::transaction(function () use ($user, $therapist) {
            Booking::where('user_id', $user->id)->orWhere('email', $user->email)->each($this->anonymise(...));
            Enquiry::where('user_id', $user->id)->orWhere('email', $user->email)->forceDelete();
            WaitingListEntry::where('email', $user->email)->delete();
            NewsletterSubscriber::where('email', $user->email)->delete();
            $user->favourites()->detach();
            $user->savedArticles()->detach();
            $user->notifications()->delete();

            if ($therapist !== null) {
                $therapist->documents->each($this->documents->delete(...));
                Storage::disk('public')->delete(array_filter([$therapist->photo_path, $therapist->cover_path]));
                $therapist->articles()->withTrashed()->forceDelete();
                MediaFile::where('therapist_id', $therapist->id)->each($this->media->takeDown(...));
                $therapist->calendarIntegration()->delete();
                $therapist->locations()->update(['street_address' => null, 'telephone' => null, 'directions' => null]);
                $therapist->update([
                    'display_name' => 'Former practitioner', 'slug' => null, 'status' => TherapistStatus::Suspended,
                    'short_intro' => null, 'biography' => null, 'philosophy' => null, 'treatment_approach' => null,
                    'telephone' => null, 'whatsapp' => null, 'website' => null, 'gender' => null,
                    'photo_path' => null, 'cover_path' => null,
                ]);
                $this->listings->refresh($therapist);
                $therapist->delete();
            }

            $user->forceFill([
                'first_name' => 'Deleted', 'last_name' => 'user', 'email' => "deleted-{$user->id}@invalid.therapista",
                'phone' => null, 'password' => Str::random(60), 'two_factor_secret' => null, 'two_factor_recovery_codes' => null,
            ])->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->delete();
        });

        $this->audit->record('privacy.account_erased', $user);
    }

    /** @return array{enquiries: int, messages: int} */
    public function applyRetention(): array
    {
        $enquiries = Enquiry::withTrashed()
            ->where('created_at', '<', now()->subMonths($this->settings->integer('privacy.enquiry_retention_months')))->forceDelete();
        $messages = Booking::whereNotNull('message')
            ->where('ends_at', '<', now()->subMonths($this->settings->integer('privacy.booking_message_retention_months')))
            ->update(['message' => null]);

        return ['enquiries' => (int) $enquiries, 'messages' => $messages];
    }

    private function anonymise(Booking $booking): void
    {
        if ($booking->status->isOccupying() && $booking->starts_at->isFuture()) {
            $from = $booking->status;
            $booking->status = BookingStatus::CancelledByClient;
            $booking->cancelled_at = now();
            $booking->history()->create(['from_status' => $from, 'to_status' => $booking->status, 'actor' => 'system', 'note' => 'Client account erased']);
        }

        $booking->fill(['first_name' => 'Deleted', 'last_name' => 'client', 'email' => 'deleted@invalid.therapista', 'phone' => '', 'message' => null, 'user_id' => null])->save();
    }
}
