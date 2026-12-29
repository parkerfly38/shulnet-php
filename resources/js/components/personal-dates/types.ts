export type DateType = 'birthday' | 'anniversary' | 'yahrzeit';

export interface PersonalDate {
    id: number;
    type: DateType;
    name: string;
    hebrew_name: string | null;
    relationship: string | null;
    notes: string | null;
    calendar: 'hebrew' | 'gregorian';
    day: number;
    /** A Hebrew month's name, or "1" to "12". */
    month: string;
    year: number | null;
    /** Yahrzeits only. Official ones are kept by the office. */
    status: 'pending' | 'declined' | 'official' | null;
    /** YYYY-MM-DD */
    next: string | null;
}

export const TYPE_LABELS: Record<DateType, string> = { birthday: 'Birthday', anniversary: 'Anniversary', yahrzeit: 'Yahrzeit' };

export function civilMonths(locale: string): string[] {
    const format = new Intl.DateTimeFormat(locale, { month: 'long' });
    return Array.from({ length: 12 }, (_, month) => format.format(new Date(2024, month, 1)));
}

/** "10 Shevat 5787" or "January 18, 2027", with or without the year. */
export function formatYearly(date: Pick<PersonalDate, 'calendar' | 'day' | 'month' | 'year'>, locale: string, t: (key: string) => string): string {
    if (date.calendar === 'hebrew') return [date.day, t(date.month), date.year].filter(Boolean).join(' ');
    return new Date(date.year ?? 2024, Number(date.month) - 1, date.day).toLocaleDateString(locale, {
        month: 'long',
        day: 'numeric',
        ...(date.year ? { year: 'numeric' } : {}),
    });
}

/** A YYYY-MM-DD calendar day, so no time zone applies. */
export function formatDay(date: string, locale: string): string {
    return new Date(`${date.slice(0, 10)}T00:00:00`).toLocaleDateString(locale, { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });
}
