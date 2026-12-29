import { useMemo } from 'react';
import { useTranslation } from '@/hooks/use-translation';

export interface PublicEvent {
    id: number;
    name: string;
    tagline: string | null;
    start: string;
    end: string | null;
    all_day: boolean;
    location: string | null;
    members_only: boolean;
    calendar: string | null;
    registration: boolean;
    url: string;
}

/** Event times are wall-clock times in the synagogue's time zone; parse them without a zone so they display as-is. */
export function parseLocal(value: string): Date {
    const [d, t = '00:00:00'] = value.split('T');
    const [y, m, day] = d.split('-').map(Number);
    const [h, min] = t.split(':').map(Number);
    return new Date(y, m - 1, day, h, min);
}

export function useEventFormat() {
    const { locale } = useTranslation();
    return useMemo(() => {
        const date = new Intl.DateTimeFormat(locale, { weekday: 'short', month: 'short', day: 'numeric' });
        const time = new Intl.DateTimeFormat(locale, { hour: 'numeric', minute: '2-digit' });
        const sameDay = (a: Date, b: Date) => a.toDateString() === b.toDateString();
        return {
            time: (value: string) => time.format(parseLocal(value)),
            when: (e: Pick<PublicEvent, 'start' | 'end' | 'all_day'>) => {
                const start = parseLocal(e.start);
                const end = e.end ? parseLocal(e.end) : null;
                if (e.all_day) return end && !sameDay(start, end) ? `${date.format(start)} – ${date.format(end)}` : date.format(start);
                if (end && sameDay(start, end)) return `${date.format(start)} · ${time.format(start)} – ${time.format(end)}`;
                return end ? `${date.format(start)} ${time.format(start)} – ${date.format(end)} ${time.format(end)}` : `${date.format(start)} · ${time.format(start)}`;
            },
        };
    }, [locale]);
}
