<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Channels\SmsChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Every message Therapista sends. NotificationCentre writes the words; this
 * decides the channels. Queue payloads are encrypted, since they carry names
 * and appointment times.
 */
class PlatformNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    /** @param list<string> $lines */
    public function __construct(
        public readonly string $topic,
        public readonly string $subject,
        public readonly array $lines,
        public readonly ?string $actionText = null,
        public readonly ?string $actionUrl = null,
        public readonly ?string $dashboardText = null,
        public readonly ?string $sms = null,
        public readonly bool $essential = false,
        public readonly ?string $replyTo = null,
    ) {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        if ($notifiable instanceof AnonymousNotifiable) {
            return ['mail'];
        }

        if (! $notifiable instanceof User) {
            return [];
        }

        return array_values(array_filter([
            $this->essential || $notifiable->wantsNotification($this->topic) ? 'mail' : null,
            $this->dashboardText !== null ? 'database' : null,
            $this->sms !== null && filled($notifiable->phone) && $notifiable->wantsNotification($this->topic, 'sms')
                ? SmsChannel::class : null,
        ]));
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->subject)
            ->greeting($notifiable instanceof User ? "Hello {$notifiable->first_name}," : 'Hello,');

        foreach ($this->lines as $line) {
            $mail->line($line);
        }

        if ($this->actionText !== null && $this->actionUrl !== null) {
            $mail->action($this->actionText, $this->actionUrl);
        }

        if ($this->replyTo !== null) {
            $mail->replyTo($this->replyTo);
        }

        return $mail->salutation('The Therapista team');
    }

    public function toSms(object $notifiable): string
    {
        return (string) $this->sms;
    }

    /** @return array{topic: string, text: string|null, url: string|null} */
    public function toArray(object $notifiable): array
    {
        return ['topic' => $this->topic, 'text' => $this->dashboardText, 'url' => $this->actionUrl];
    }
}
