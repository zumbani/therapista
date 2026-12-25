<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\NotificationCentre;
use App\Services\PrivacyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class NotificationController extends Controller
{
    public function index(Request $request): Response
    {
        $notifications = $request->user()->notifications()->paginate(20);

        return Inertia::render('settings/Notifications', [
            'inbox' => $notifications->through(fn ($notification) => [
                'id' => $notification->id, 'text' => $notification->data['text'] ?? '', 'url' => $notification->data['url'] ?? null,
                'read' => $notification->read_at !== null, 'ago' => $notification->created_at?->diffForHumans(),
            ]),
        ]);
    }

    public function read(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->when($request->filled('id'), fn ($query) => $query->whereKey($request->string('id')))->update(['read_at' => now()]);

        return back();
    }

    public function edit(Request $request): Response
    {
        $user = $request->user();
        $audience = $user->therapist !== null ? 'therapist' : 'client';

        return Inertia::render('settings/NotificationPreferences', [
            'topics' => collect(NotificationCentre::TOPICS)->filter(fn (array $topic) => in_array($topic['audience'], ['both', $audience], true))->map(fn (array $topic, string $key) => [
                'key' => $key, 'label' => $topic['label'], 'mail' => $user->wantsNotification($key), 'sms' => $user->wantsNotification($key, 'sms'),
            ])->values(),
            'smsAvailable' => filled(config('therapista.sms.driver')) && filled($user->phone),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'topics' => ['required', 'array'],
            'topics.*.key' => ['required', 'in:'.implode(',', array_keys(NotificationCentre::TOPICS))],
            'topics.*.mail' => ['required', 'boolean'], 'topics.*.sms' => ['required', 'boolean'],
        ]);

        foreach ($data['topics'] as $topic) {
            foreach (['mail', 'sms'] as $channel) {
                $request->user()->notificationPreferences()->updateOrCreate(['topic' => $topic['key'], 'channel' => $channel], ['enabled' => $topic[$channel]]);
            }
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Preferences saved.']);

        return back();
    }

    /** POPIA access request, answered on the spot for signed-in people. */
    public function export(Request $request, PrivacyService $privacy): StreamedResponse
    {
        $data = $privacy->export($request->user());

        return response()->streamDownload(fn () => print json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'therapista-my-information.json', ['Content-Type' => 'application/json']);
    }
}
