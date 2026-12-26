<?php

namespace App\Http\Presenters;

use App\Enums\ConsultationMode;
use App\Models\Booking;
use App\Models\BookingStatusHistory;
use App\Services\Impersonation;
use App\Support\Money;

class BookingPresenter
{
    public function __construct(private readonly Impersonation $impersonation) {}

    /** @return array<string, mixed> What both sides may see. */
    public function summary(Booking $booking): array
    {
        return [
            'reference' => $booking->reference,
            'status' => $booking->status->value,
            'status_label' => $booking->status->label(),
            'service' => $booking->service_name,
            'duration' => $booking->duration_minutes,
            'fee' => Money::format($booking->fee_cents),
            'mode' => $booking->mode->value,
            'mode_label' => $booking->mode->label(),
            'channel' => $booking->online_channel?->label(),
            'date' => $booking->localStart()->format('Y-m-d'),
            'date_label' => $booking->localStart()->format('l, j F Y'),
            'time' => $booking->localStart()->format('H:i'),
            'end_time' => $booking->localEnd()->format('H:i'),
            'area' => $booking->location?->areaLabel(),
            'is_upcoming' => $booking->ends_at->isFuture(),
        ];
    }

    /** @return array<string, mixed> */
    public function forClient(Booking $booking): array
    {
        $therapist = $booking->therapist;
        $showAddress = $booking->location !== null && ($booking->status->isAgreed() || ! $booking->location->hide_address);

        $visitTo = $showAddress ? $booking->location : null;

        return [
            ...$this->summary($booking),
            'therapist' => [
                'name' => $therapist->display_name,
                'title' => $therapist->professional_title,
                'photo' => $therapist->photoUrl(),
                'slug' => $therapist->is_listed ? $therapist->slug : null,
            ],
            'location_name' => $booking->location?->name,
            'address' => $visitTo?->fullAddress(),
            'directions' => $visitTo?->directions,
            'online_instructions' => $booking->mode === ConsultationMode::Online && $booking->status->isAgreed()
                ? $therapist->bookingSettings?->online_instructions : null,
            'payment_arrangements' => $therapist->payment_arrangements,
            'can_cancel' => $booking->clientMayCancel(),
            'can_reschedule' => $booking->clientMayReschedule(),
            'cancel_notice_hours' => $booking->cancel_notice_hours,
            'reschedule_notice_hours' => $booking->reschedule_notice_hours,
            'manage_url' => $booking->manageUrl(),
            'proposed' => $this->proposal($booking),
        ];
    }

    /** @return array<string, mixed> */
    public function forTherapist(Booking $booking, bool $detailed = false): array
    {
        $data = [
            ...$this->summary($booking),
            'client' => $booking->clientName(),
            'location_name' => $booking->location?->name,
        ];

        if ($detailed) {
            $hides = $this->impersonation->hidesClientMessages();
            $proposal = $this->proposal($booking);
            $data += [
                'email' => $booking->email,
                'phone' => $booking->phone,
                'message' => $hides ? null : $booking->message,
                'hidden' => $hides,
                'has_started' => $booking->starts_at->isPast(),
                'cancellation_reason' => $hides ? null : $booking->cancellation_reason,
                'proposed' => $hides && $proposal !== null ? [...$proposal, 'reason' => null] : $proposal,
                'slug' => $booking->therapist->slug,
                'service_id' => $booking->therapist_service_id,
                'location_id' => $booking->practice_location_id,
                'created' => $booking->created_at?->setTimezone($booking->timezone)->format('j M Y, H:i'),
                'history' => $booking->history->map(fn (BookingStatusHistory $row) => [
                    'label' => $row->to_status->label(),
                    'actor' => match ($row->actor) {
                        'client' => 'Client', 'therapist' => 'You', default => 'Therapista'
                    },
                    'note' => $hides ? null : $row->note,
                    'at' => $row->created_at?->setTimezone($booking->timezone)->format('j M Y, H:i'),
                ])->all(),
            ];
        }

        return $data;
    }

    /** @return array{label: string, reason: string|null}|null */
    private function proposal(Booking $booking): ?array
    {
        $request = $booking->rescheduleRequests()->where('status', 'pending')->latest('id')->first();

        return $request === null ? null : [
            'label' => $request->proposed_starts_at->setTimezone($booking->timezone)->format('l, j F Y, H:i'),
            'reason' => $request->reason,
        ];
    }
}
