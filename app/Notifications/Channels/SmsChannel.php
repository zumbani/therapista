<?php

namespace App\Notifications\Channels;

use App\Models\User;
use App\Notifications\PlatformNotification;
use Illuminate\Support\Facades\Http;

/** Optional SMS through BulkSMS. Without SMS_DRIVER it does nothing. */
class SmsChannel
{
    public static function isConfigured(): bool
    {
        return config('therapista.sms.driver') === 'bulksms' && filled(config('therapista.sms.bulksms.token_id'));
    }

    public function send(User $notifiable, PlatformNotification $notification): void
    {
        if (! self::isConfigured()) {
            return;
        }

        Http::timeout(15)
            ->withBasicAuth(config('therapista.sms.bulksms.token_id'), config('therapista.sms.bulksms.token_secret'))
            ->post('https://api.bulksms.com/v1/messages', [
                'to' => self::international((string) $notifiable->phone),
                'body' => $notification->toSms($notifiable),
            ])->throw();
    }

    public static function international(string $phone): string
    {
        $digits = (string) preg_replace('/\D+/', '', $phone);

        return '+'.(str_starts_with($digits, '0') ? '27'.substr($digits, 1) : $digits);
    }
}
