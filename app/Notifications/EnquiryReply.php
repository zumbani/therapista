<?php

namespace App\Notifications;

use App\Models\EnquiryMessage;
use App\Support\RichText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Throwable;

/**
 * A therapist's reply to a client. The email goes to the address on the enquiry
 * and shows that it came through Therapista. A client with an account also sees
 * it in the dashboard.
 */
class EnquiryReply extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    public readonly int $messageId;

    private readonly string $therapistName;

    private readonly string $url;

    /** @var list<string> */
    private readonly array $lines;

    public function __construct(EnquiryMessage $message)
    {
        $enquiry = $message->enquiry;
        $this->messageId = $message->id;
        $this->therapistName = $enquiry->therapist->display_name;
        $this->url = $enquiry->clientUrl();
        $this->lines = array_values(array_filter(array_map(trim(...), explode("\n", RichText::plain($message->body))), filled(...)));
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return $notifiable instanceof AnonymousNotifiable ? ['mail'] : ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->from(config('mail.from.address'), "{$this->therapistName} via Therapista")
            ->subject("{$this->therapistName} replied to your enquiry")
            ->greeting("{$this->therapistName} replied to your enquiry");

        foreach ($this->lines as $line) {
            $mail->line($line);
        }

        return $mail->action('Read and reply on Therapista', $this->url)
            ->line("{$this->therapistName} sent you this email through Therapista. To answer, please use the button above. Replies to this email address are not read.")
            ->salutation($this->therapistName);
    }

    /** @return array{topic: string, text: string, url: string} */
    public function toArray(object $notifiable): array
    {
        return ['topic' => 'enquiries', 'text' => "{$this->therapistName} replied to your enquiry", 'url' => $this->url];
    }

    public function failed(Throwable $exception): void
    {
        EnquiryMessage::whereKey($this->messageId)->update(['email_failed_at' => now()]);
    }
}
