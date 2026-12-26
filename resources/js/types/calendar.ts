export type SlotState =
    | 'open'
    | 'break'
    | 'appointment'
    | 'request'
    | 'booked'
    | 'unavailable'
    | 'google';

export type CalendarItem = {
    starts_at: string;
    ends_at: string;
    from: string;
    until: string;
    state: SlotState;
    label: string | null;
    booking: string | null;
    block: number | null;
};

export type CalendarSlot = CalendarItem & {
    only: string | null;
    is_past: boolean;
    hint: string | null;
};

export type CalendarDay = {
    date: string;
    status: 'open' | 'special' | 'closed' | 'holiday' | 'blocked';
    reason: string | null;
    holiday: string | null;
    special: { start_time: string; end_time: string } | null;
    slots: CalendarSlot[];
    extras: CalendarItem[];
};

export type CalendarWeek = {
    start: string;
    today: string;
    days: CalendarDay[];
};

export type WorkingHour = {
    weekday: number;
    start_time: string;
    end_time: string;
    mode: string | null;
    practice_location_id: number | null;
};

export type DayChange = {
    id: number;
    date: string;
    is_closed: boolean;
    hours: string | null;
    reason: string | null;
};

export type Holiday = { name: string; date: string };

export type Session = { name: string; mode: string; minutes: number };

export type CalendarSettings = {
    confirmation_mode: string;
    slot_interval_minutes: number;
    buffer_minutes: number;
    min_notice_hours: number;
    max_window_days: number;
    cancel_notice_hours: number;
    reschedule_notice_hours: number;
    cancellation_policy: string | null;
    online_instructions: string | null;
    closed_on_public_holidays: boolean;
    waiting_list_enabled: boolean;
};

export type GoogleStatus = {
    configured: boolean;
    status: string | null;
    account: string | null;
    error: string | null;
    synced: string | null;
};
