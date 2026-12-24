/** The rules of a service, as App\Services\WorshipSchedule\ServiceRule stores them, and their wording. */
export interface ServiceRule {
    days: string[];
    /** 0 = Sunday; empty for any */
    weekdays: number[];
    anchor: string;
    time: string | null;
    offset: number;
    round_to: number;
    rounding: 'nearest' | 'down' | 'up';
}

export interface Service {
    id: number;
    name: string;
    location: string | null;
    duration_minutes: number | null;
    active: boolean;
    rules: ServiceRule[];
}

type Translate = (key: string, replacements?: Record<string, string | number>) => string;

/** In the order the server prefers them: the most particular first. */
export const DAY_TYPES: Record<string, string> = {
    yom_tov: 'Yom Tov',
    shabbat: 'Shabbat',
    erev: 'Eve of Shabbat or Yom Tov',
    fast: 'Fast day',
    rosh_chodesh: 'Rosh Chodesh',
    chol_hamoed: 'Chol HaMoed',
    minor_holiday: 'Chanukah and Purim',
    weekday: 'Weekday',
};

export const FIXED = 'fixed';

/** What a time can be counted from, in the order of the day. */
export const ANCHORS: Record<string, string> = {
    [FIXED]: 'Fixed time',
    dawn: 'Dawn (Alot HaShachar)',
    misheyakir: 'Earliest Tallit and Tefillin (Misheyakir)',
    sunrise: 'Sunrise (HaNetz)',
    shema: 'Latest Shema (Gra)',
    tefillah: 'Latest Shacharit (Gra)',
    midday: 'Midday (Chatzot)',
    mincha_gedola: 'Earliest Mincha (Mincha Gedola)',
    mincha_ketana: 'Mincha Ketana',
    plag_hamincha: 'Plag HaMincha',
    candle_lighting: 'Candle lighting',
    sunset: 'Sunset (Shkiah)',
    nightfall: 'Nightfall (Tzeit HaKochavim)',
    havdalah: 'Havdalah',
};

/** A rule while it is being edited: the offset is a number of minutes (as typed) and a direction. */
export interface RuleDraft extends Omit<ServiceRule, 'offset'> {
    minutes: string;
    before: boolean;
}

export const newDraft = (): RuleDraft => ({ days: ['weekday'], weekdays: [], anchor: FIXED, time: '', minutes: '0', before: true, round_to: 5, rounding: 'nearest' });

export const toDraft = ({ offset, ...rule }: ServiceRule): RuleDraft => ({ ...rule, minutes: String(Math.abs(offset)), before: offset <= 0 });

export const fromDraft = ({ minutes, before, ...rule }: RuleDraft): ServiceRule => ({ ...rule, offset: (before ? -1 : 1) * Math.abs(Number(minutes)) });

/** January 1, 2023 was a Sunday. */
export const weekdayName = (day: number, locale: string, style: 'long' | 'short' = 'long') =>
    new Intl.DateTimeFormat(locale, { weekday: style }).format(new Date(2023, 0, 1 + day));

export const clock = (hour: number, minute: number, locale: string) =>
    new Intl.DateTimeFormat(locale, { hour: 'numeric', minute: '2-digit' }).format(new Date(2023, 0, 1, hour, minute));

/** "Weekday (Sun, Mon): 15 minutes before Sunset, to the nearest 5 minutes" */
export function describeRule(rule: ServiceRule, t: Translate, locale: string): string {
    const days = rule.days.map((day) => t(DAY_TYPES[day])).join(', ');
    const weekdays = rule.weekdays.length > 0 ? ` (${rule.weekdays.map((day) => weekdayName(day, locale, 'short')).join(', ')})` : '';

    if (rule.anchor === FIXED) {
        const [hour, minute] = (rule.time ?? '0:0').split(':').map(Number);
        return `${days}${weekdays}: ${clock(hour, minute, locale)}`;
    }

    const zman = t(ANCHORS[rule.anchor]);
    const minutes = Math.abs(rule.offset);
    const when = rule.offset === 0 ? zman : t(rule.offset < 0 ? ':minutes minutes before :zman' : ':minutes minutes after :zman', { minutes, zman });
    const rounding = {
        nearest: 'to the nearest :minutes minutes',
        down: 'rounded down to :minutes minutes',
        up: 'rounded up to :minutes minutes',
    }[rule.rounding];

    return `${days}${weekdays}: ${when}${rule.round_to > 1 ? `, ${t(rounding, { minutes: rule.round_to })}` : ''}`;
}
