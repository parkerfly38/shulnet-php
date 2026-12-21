export type Frequency = 'daily' | 'weekly' | 'monthly';

export interface RecurrenceRule {
    frequency: Frequency;
    interval: number;
    by_day: string[];
    monthly_mode: 'day_of_month' | 'weekday' | null;
    until: string | null;
    count: number | null;
}

export const WEEKDAYS: { code: string; label: string }[] = [
    { code: 'MO', label: 'Mon' },
    { code: 'TU', label: 'Tue' },
    { code: 'WE', label: 'Wed' },
    { code: 'TH', label: 'Thu' },
    { code: 'FR', label: 'Fri' },
    { code: 'SA', label: 'Sat' },
    { code: 'SU', label: 'Sun' },
];

const JS_DAY_TO_CODE = ['SU', 'MO', 'TU', 'WE', 'TH', 'FR', 'SA'];
const ORDINALS = ['1st', '2nd', '3rd', '4th'];
const DAY_NAMES: Record<string, string> = {
    MO: 'Monday',
    TU: 'Tuesday',
    WE: 'Wednesday',
    TH: 'Thursday',
    FR: 'Friday',
    SA: 'Saturday',
    SU: 'Sunday',
};

type T = (key: string, replacements?: Record<string, string | number>) => string;

/** Weekday code ("TU") of a Y-m-d date, read as a calendar date (no time zone shift). */
export function weekdayCode(date: string): string | null {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(date)) return null;
    const [y, m, d] = date.split('-').map(Number);
    return JS_DAY_TO_CODE[new Date(Date.UTC(y, m - 1, d)).getUTCDay()];
}

/** "2nd Tuesday" / "last Friday" for the monthly-by-weekday option. Matches Recurrence::weekdayPosition. */
export function weekdayPositionLabel(date: string, t: T): string {
    const code = weekdayCode(date);
    if (!code) return '';
    const day = Number(date.slice(8, 10));
    const nth = Math.floor((day - 1) / 7);
    const dayName = t(DAY_NAMES[code]);
    return nth >= 4 ? t('last :day', { day: dayName }) : t(':nth :day', { nth: t(ORDINALS[nth]), day: dayName });
}

/** A short description such as "Every 2 weeks on Mon, Wed, 10 times". */
export function describeRule(rule: RecurrenceRule, startDate: string, t: T): string {
    const n = rule.interval || 1;
    let text: string;

    if (rule.frequency === 'daily') {
        text = n === 1 ? t('Every day') : t('Every :n days', { n });
    } else if (rule.frequency === 'weekly') {
        const codes = rule.by_day.length ? rule.by_day : [weekdayCode(startDate) ?? ''];
        const days = WEEKDAYS.filter((d) => codes.includes(d.code))
            .map((d) => t(d.label))
            .join(', ');
        text = n === 1 ? t('Every week on :days', { days }) : t('Every :n weeks on :days', { n, days });
    } else {
        const on = rule.monthly_mode === 'weekday' ? weekdayPositionLabel(startDate, t) : t('day :day', { day: Number(startDate.slice(8, 10)) });
        text = n === 1 ? t('Every month on the :on', { on }) : t('Every :n months on the :on', { n, on });
    }

    if (rule.count) {
        return `${text}, ${t(':count times', { count: rule.count })}`;
    }
    if (rule.until) {
        return `${text}, ${t('until :date', { date: rule.until })}`;
    }
    return text;
}
