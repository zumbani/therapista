/**
 * Calendar arithmetic on plain "YYYY-MM-DD" text. The server sends every time
 * already converted to South African time, so the browser's own zone never matters.
 */
export function todayInSouthAfrica(): string {
    return new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Africa/Johannesburg',
    }).format(new Date());
}

const utc = (date: string) => new Date(`${date}T00:00:00Z`);

export function addDays(date: string, days: number): string {
    const value = utc(date);
    value.setUTCDate(value.getUTCDate() + days);

    return value.toISOString().slice(0, 10);
}

export function addMonths(month: string, count: number): string {
    const value = utc(`${month}-01`);
    value.setUTCMonth(value.getUTCMonth() + count);

    return value.toISOString().slice(0, 7);
}

/** Monday is 0. */
export const weekday = (date: string) => (utc(date).getUTCDay() + 6) % 7;

export function daysInMonth(month: string): string[] {
    const count = new Date(
        Date.UTC(Number(month.slice(0, 4)), Number(month.slice(5)), 0),
    ).getUTCDate();

    return Array.from(
        { length: count },
        (_, index) => `${month}-${String(index + 1).padStart(2, '0')}`,
    );
}

const format = (options: Intl.DateTimeFormatOptions) => (date: string) =>
    new Intl.DateTimeFormat('en-ZA', { timeZone: 'UTC', ...options }).format(
        utc(date),
    );

export const longDate = format({
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
});
export const shortDate = format({
    weekday: 'short',
    day: 'numeric',
    month: 'short',
});
export const monthName = (month: string) =>
    format({ month: 'long', year: 'numeric' })(`${month}-01`);
