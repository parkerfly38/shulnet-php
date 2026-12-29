/** Times are wall-clock times where the synagogue is, "YYYY-MM-DDTHH:MM:SS"; no time zone applies. */
export interface Period {
    start: string;
    end: string;
}

export type ResourceKind = 'room' | 'item';

/** Weekday (0 is Sunday) to opening hours, "HH:MM". A missing day is closed. */
export type WeeklyHours = Record<number, { from: string; to: string }>;

export interface InvoiceLink {
    id: number;
    invoice_number: string;
    status: string;
}

export const KIND_LABELS: Record<ResourceKind, string> = { room: 'Room', item: 'Item' };

/** What the request forms send: "YYYY-MM-DDTHH:MM". */
export interface BookingTimes {
    starts_at: string;
    ends_at: string;
}

export function weekdayNames(locale: string, weekday: 'long' | 'short'): string[] {
    const format = new Intl.DateTimeFormat(locale, { weekday });
    return Array.from({ length: 7 }, (_, day) => format.format(new Date(2024, 0, 7 + day)));
}
