<?php

namespace App\Http\Presenters;

use App\Models\Enquiry;
use App\Models\EnquiryMessage;
use App\Support\RichText;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

class EnquiryPresenter
{
    /** @return array<string, mixed> A row in the therapist's inbox. */
    public function forTherapist(Enquiry $enquiry): array
    {
        return [
            ...$this->row($enquiry),
            'name' => $enquiry->name,
            'photo' => null,
            'is_unread' => $enquiry->therapist_unread,
            'is_mine' => $enquiry->latestReply?->is_from_client === false,
            'status' => $enquiry->status->value,
            'status_label' => $enquiry->status->label(),
        ];
    }

    /** @return array<string, mixed> A row in the client's inbox. */
    public function forClient(Enquiry $enquiry): array
    {
        return [
            ...$this->row($enquiry),
            'name' => $enquiry->therapist->display_name,
            'photo' => $enquiry->therapist->photoUrl(),
            'is_unread' => $enquiry->client_unread,
            'is_mine' => $enquiry->latestReply === null || $enquiry->latestReply->is_from_client,
        ];
    }

    /** @return array<string, mixed> The conversation as the client sees it, with or without an account. */
    public function conversation(Enquiry $enquiry): array
    {
        $therapist = $enquiry->therapist;

        return [
            'uuid' => $enquiry->uuid,
            'therapist' => $therapist->display_name,
            'client' => $enquiry->name,
            'profile_url' => $therapist->is_listed && ! $therapist->trashed() ? "/therapists/{$therapist->slug}" : null,
            'can_reply' => ! $therapist->trashed(),
            'messages' => $this->messages($enquiry),
        ];
    }

    /** @return list<array<string, mixed>> Oldest first, starting with the enquiry. */
    public function messages(Enquiry $enquiry): array
    {
        return [
            ['id' => 0, 'from_client' => true, 'body' => $enquiry->message, 'at' => $this->at($enquiry->created_at), 'email' => null],
            ...$enquiry->messages->map(fn (EnquiryMessage $message) => [
                'id' => $message->id,
                'from_client' => $message->is_from_client,
                'body' => $message->body,
                'at' => $this->at($message->created_at),
                'email' => match (true) {
                    $message->is_from_client => null,
                    $message->emailed_at !== null => 'sent',
                    $message->email_failed_at !== null => 'failed',
                    default => 'sending',
                },
            ])->all(),
        ];
    }

    public function at(?CarbonInterface $time): ?string
    {
        return $time?->setTimezone(config('therapista.timezone'))->format('j M Y, H:i');
    }

    /** @return array<string, mixed> */
    private function row(Enquiry $enquiry): array
    {
        $time = ($enquiry->last_message_at ?? $enquiry->created_at)?->setTimezone(config('therapista.timezone'));
        $now = now(config('therapista.timezone'));

        return [
            'uuid' => $enquiry->uuid,
            'preview' => Str::limit(Str::squish(RichText::plain($enquiry->latestReply->body ?? $enquiry->message)), 160),
            'count' => 1 + (int) $enquiry->messages_count,
            // Like an email list: the time today, the day before that.
            'time' => $time?->format(match (true) {
                $time->isSameDay($now) => 'H:i',
                $time->isSameYear($now) => 'j M',
                default => 'j M Y',
            }),
        ];
    }
}
