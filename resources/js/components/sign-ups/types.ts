export interface Slot {
    id: number;
    label: string;
    /** YYYY-MM-DD */
    date: string;
    /** HH:MM */
    start_time: string | null;
    price: string;
}

/** A slot as edited: new ones have no id yet, and taken ones are locked. */
export interface SlotDraft {
    /** Tells rows apart in the list; not saved. */
    key: string;
    id: number | null;
    label: string;
    date: string;
    start_time: string;
    price: string;
    is_taken: boolean;
}

export interface CareAlert {
    id: number;
    name: string;
    alert: string;
    member: string | null;
}

export interface GlAccount {
    id: number;
    account_code: string;
    account_name: string;
}

export interface SheetOptions {
    glAccounts: GlAccount[];
    careAlerts: CareAlert[];
}

/** "Fri, Jan 8, 2027, 6:30 PM", in the reader's language. The date is a calendar day, so no time zone applies. */
export function formatSlotTime(slot: Pick<Slot, 'date' | 'start_time'>, locale: string): string {
    const when = new Date(`${slot.date}T${slot.start_time || '00:00'}:00`);
    return when.toLocaleString(locale, {
        weekday: 'short', month: 'short', day: 'numeric', year: 'numeric',
        ...(slot.start_time ? { hour: 'numeric', minute: '2-digit' } : {}),
    });
}

/** YYYY-MM-DD moved by a number of days. */
export function addDays(date: string, days: number): string {
    const moved = new Date(`${date}T00:00:00Z`);
    moved.setUTCDate(moved.getUTCDate() + days);
    return moved.toISOString().slice(0, 10);
}
