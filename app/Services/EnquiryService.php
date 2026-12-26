<?php

namespace App\Services;

use App\Enums\EnquiryStatus;
use App\Models\Enquiry;
use App\Models\Therapist;
use App\Models\User;
use App\Support\BlindIndex;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EnquiryService
{
    public function __construct(
        private readonly NotificationCentre $notifications,
        private readonly AnalyticsService $analytics,
        private readonly ConsentService $consents,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array<string, mixed> $data */
    public function submit(Therapist $therapist, array $data, ?User $user, ?string $ip): Enquiry
    {
        $email = Str::lower($data['email']);
        $fingerprint = BlindIndex::of(hash('sha256', "{$therapist->id}|{$email}|".Str::squish(Str::lower($data['message']))));

        // A double click or a resent form returns the enquiry already made.
        $existing = Enquiry::where('fingerprint', $fingerprint)->where('created_at', '>', now()->subDay())->first();

        if ($existing !== null) {
            return $existing;
        }

        $enquiry = DB::transaction(function () use ($therapist, $data, $user, $email, $fingerprint, $ip) {
            $enquiry = Enquiry::create([
                'uuid' => (string) Str::uuid(),
                'therapist_id' => $therapist->id,
                'user_id' => $user?->id,
                'practice_location_id' => $data['practice_location_id'] ?? null,
                'name' => $data['name'],
                'email' => $email,
                'phone' => $data['phone'] ?? null,
                'preferred_mode' => $data['preferred_mode'] ?? null,
                'contact_method' => $data['contact_method'],
                'message' => $data['message'],
                'status' => EnquiryStatus::New,
                'is_spam' => $this->looksLikeSpam($data['message'], $email),
                'fingerprint' => $fingerprint,
                'consented_at' => now(),
            ]);
            $enquiry->history()->create(['to_status' => EnquiryStatus::New]);
            $this->consents->record($email, 'enquiry', $user, $ip);

            return $enquiry;
        });

        $this->audit->record('enquiry.submitted', $enquiry, $enquiry->is_spam ? 'Held as spam' : null);

        // Suspected spam stays in the dashboard's spam list and sends no email.
        if (! $enquiry->is_spam) {
            $this->analytics->increment($therapist, 'enquiries');
            $this->notifications->enquiryReceived($enquiry);
        }

        return $enquiry;
    }

    public function changeStatus(Enquiry $enquiry, EnquiryStatus $status, ?User $actor): void
    {
        if ($enquiry->status === $status) {
            return;
        }

        DB::transaction(function () use ($enquiry, $status, $actor) {
            $enquiry->history()->create(['from_status' => $enquiry->status, 'to_status' => $status, 'actor_id' => $actor?->id]);
            $enquiry->update(['status' => $status, 'read_at' => $enquiry->read_at ?? now()]);
        });
    }

    /** Opening a message marks it as read. */
    public function markRead(Enquiry $enquiry, User $actor): void
    {
        $enquiry->update(['therapist_unread' => false, 'read_at' => $enquiry->read_at ?? now()]);

        if ($enquiry->status === EnquiryStatus::New && ! $enquiry->is_spam) {
            $this->changeStatus($enquiry, EnquiryStatus::Read, $actor);
        }
    }

    /** The client gets the reply by email and in their account. */
    public function replyAsTherapist(Enquiry $enquiry, string $body, User $actor): void
    {
        DB::transaction(function () use ($enquiry, $body, $actor) {
            $message = $enquiry->messages()->create(['user_id' => $actor->id, 'is_from_client' => false, 'body' => $body]);
            $enquiry->update(['client_unread' => true, 'therapist_unread' => false, 'last_message_at' => now()]);
            $this->changeStatus($enquiry, EnquiryStatus::Contacted, $actor);
            $this->notifications->enquiryAnswered($message);
        });
        $this->audit->record('enquiry.replied', $enquiry);
    }

    /** An answer brings a closed or archived enquiry back to the inbox. */
    public function replyAsClient(Enquiry $enquiry, string $body, ?User $user): void
    {
        DB::transaction(function () use ($enquiry, $body, $user) {
            $enquiry->messages()->create(['user_id' => $user?->id, 'is_from_client' => true, 'body' => $body]);
            $enquiry->update(['therapist_unread' => true, 'client_unread' => false, 'last_message_at' => now()]);

            if (in_array($enquiry->status, [EnquiryStatus::Resolved, EnquiryStatus::Archived], true)) {
                $this->changeStatus($enquiry, EnquiryStatus::Read, $user);
            }

            if (! $enquiry->is_spam) {
                $this->notifications->enquiryContinued($enquiry);
            }
        });
    }

    public function markNotSpam(Enquiry $enquiry): void
    {
        if ($enquiry->is_spam) {
            $enquiry->update(['is_spam' => false]);
            $this->analytics->increment($enquiry->therapist, 'enquiries');
        }
    }

    private function looksLikeSpam(string $message, string $email): bool
    {
        $links = preg_match_all('~https?://|www\.|\[url~i', $message);
        $phrases = ['seo service', 'backlink', 'guest post', 'crypto', 'casino', 'web traffic', 'rank your', 'loan offer', 'viagra', 'onlyfans'];
        $repeated = Enquiry::where('email', $email)->where('created_at', '>', now()->subHour())->count();

        return $links >= 2 || Str::contains(Str::lower($message), $phrases) || $repeated >= 8;
    }
}
