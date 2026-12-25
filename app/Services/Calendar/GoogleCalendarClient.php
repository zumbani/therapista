<?php

namespace App\Services\Calendar;

use App\Models\CalendarIntegration;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Thin wrapper over the Google OAuth and Calendar v3 HTTP APIs. */
class GoogleCalendarClient
{
    private const API = 'https://www.googleapis.com/calendar/v3';

    // Read busy times and write only the events Therapista creates.
    private const SCOPES = 'openid email https://www.googleapis.com/auth/calendar.events';

    public static function isConfigured(): bool
    {
        return filled(config('therapista.google.client_id')) && filled(config('therapista.google.client_secret'));
    }

    public function authorizationUrl(string $state): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('therapista.google.client_id'),
            'redirect_uri' => route('therapist.google.callback'),
            'response_type' => 'code',
            'scope' => self::SCOPES,
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);
    }

    /** @return array{access_token: string, refresh_token: string|null, expires_in: int, email: string|null} */
    public function exchangeCode(string $code): array
    {
        $response = Http::asForm()->timeout(20)->post('https://oauth2.googleapis.com/token', [
            'client_id' => config('therapista.google.client_id'),
            'client_secret' => config('therapista.google.client_secret'),
            'redirect_uri' => route('therapist.google.callback'),
            'grant_type' => 'authorization_code',
            'code' => $code,
        ])->throw();

        $email = Http::withToken($response->json('access_token'))->timeout(20)
            ->get('https://openidconnect.googleapis.com/v1/userinfo')->json('email');

        return [
            'access_token' => (string) $response->json('access_token'),
            'refresh_token' => $response->json('refresh_token'),
            'expires_in' => (int) $response->json('expires_in', 3600),
            'email' => is_string($email) ? $email : null,
        ];
    }

    public function revoke(CalendarIntegration $integration): void
    {
        rescue(fn () => Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/revoke', [
            'token' => $integration->refresh_token ?? $integration->access_token,
        ]), report: false);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    public function events(CalendarIntegration $integration, array $query): array
    {
        $items = [];
        $pageToken = null;

        do {
            $page = $this->request($integration)->get($this->eventsUrl($integration), array_filter([
                ...$query, 'singleEvents' => 'true', 'maxResults' => 2500, 'pageToken' => $pageToken,
            ]))->throw();
            $items = [...$items, ...$page->json('items', [])];
            $pageToken = $page->json('nextPageToken');
        } while ($pageToken !== null);

        return array_values($items);
    }

    /** @param array<string, mixed> $event */
    public function saveEvent(CalendarIntegration $integration, array $event, ?string $eventId): string
    {
        $request = $this->request($integration);
        $response = $eventId === null
            ? $request->post($this->eventsUrl($integration), $event)
            : $request->put($this->eventsUrl($integration).'/'.rawurlencode($eventId), $event);

        // The therapist may have deleted our event by hand; put it back.
        if ($eventId !== null && in_array($response->status(), [404, 410], true)) {
            $response = $request->post($this->eventsUrl($integration), $event);
        }

        return (string) $response->throw()->json('id');
    }

    public function deleteEvent(CalendarIntegration $integration, string $eventId): void
    {
        $response = $this->request($integration)->delete($this->eventsUrl($integration).'/'.rawurlencode($eventId));

        if (! in_array($response->status(), [404, 410], true)) {
            $response->throw();
        }
    }

    private function eventsUrl(CalendarIntegration $integration): string
    {
        return self::API.'/calendars/'.rawurlencode($integration->calendar_id).'/events';
    }

    private function request(CalendarIntegration $integration): PendingRequest
    {
        if ($integration->token_expires_at === null || $integration->token_expires_at->subMinute()->isPast()) {
            $this->refreshToken($integration);
        }

        return Http::withToken((string) $integration->access_token)->acceptJson()->timeout(20);
    }

    private function refreshToken(CalendarIntegration $integration): void
    {
        $response = Http::asForm()->timeout(20)->post('https://oauth2.googleapis.com/token', [
            'client_id' => config('therapista.google.client_id'),
            'client_secret' => config('therapista.google.client_secret'),
            'refresh_token' => $integration->refresh_token,
            'grant_type' => 'refresh_token',
        ]);

        if ($this->isRevoked($response)) {
            $integration->update(['status' => 'reconnect', 'last_error' => 'Google access has expired. Please reconnect.']);

            throw new CalendarAccessRevoked('Google access has expired or was withdrawn.');
        }

        $integration->update([
            'access_token' => $response->throw()->json('access_token'),
            'token_expires_at' => now()->addSeconds((int) $response->json('expires_in', 3600)),
        ]);
    }

    private function isRevoked(Response $response): bool
    {
        return $response->status() === 400 && $response->json('error') === 'invalid_grant';
    }
}
