<?php

namespace App\Enums;

enum BookingStatus: string
{
    use HasOptions;

    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Declined = 'declined';
    case CancelledByClient = 'cancelled_by_client';
    case CancelledByTherapist = 'cancelled_by_therapist';
    case RescheduleRequested = 'reschedule_requested';
    case Rescheduled = 'rescheduled';
    case Completed = 'completed';
    case NoShow = 'no_show';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Awaiting approval',
            self::Confirmed => 'Confirmed',
            self::Declined => 'Declined',
            self::CancelledByClient => 'Cancelled by client',
            self::CancelledByTherapist => 'Cancelled by therapist',
            self::RescheduleRequested => 'Reschedule requested',
            self::Rescheduled => 'Rescheduled',
            self::Completed => 'Completed',
            self::NoShow => 'No-show',
        };
    }

    /**
     * Statuses that still hold their time in the therapist's calendar.
     *
     * @return list<self>
     */
    public static function occupying(): array
    {
        return [self::Pending, self::Confirmed, self::RescheduleRequested, self::Rescheduled];
    }

    public function isOccupying(): bool
    {
        return in_array($this, self::occupying(), true);
    }

    /** The appointment is agreed by both sides. */
    public function isAgreed(): bool
    {
        return in_array($this, [self::Confirmed, self::Rescheduled], true);
    }
}
