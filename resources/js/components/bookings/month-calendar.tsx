import { type Period, weekdayNames } from '@/components/bookings/types';
import { parseLocal, useEventFormat } from '@/components/calendar/format';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { ChevronLeft, ChevronRight } from 'lucide-react';

export interface CalendarEntry extends Period {
    id: number;
    label: string;
}

interface Props {
    /** YYYY-MM */
    month: string;
    /** YYYY-MM-DD */
    today: string;
    /** Soonest first. */
    entries: CalendarEntry[];
    /** Shown on small screens when the month has none. */
    emptyText: string;
    onMonth: (month: string) => void;
    /** Makes entries buttons. */
    onSelect?: (id: number) => void;
}

const pad = (value: number) => String(value).padStart(2, '0');
const dayKey = (date: Date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;

/** A month of bookings: a grid, or a list on small screens. */
export default function MonthCalendar({ month, today, entries, emptyText, onMonth, onSelect }: Readonly<Props>) {
    const { t, locale } = useTranslation();
    const format = useEventFormat();
    const [year, monthNumber] = month.split('-').map(Number);
    const first = new Date(year, monthNumber - 1, 1);
    const days = Array.from({ length: 42 }, (_, i) => new Date(year, monthNumber - 1, 1 - first.getDay() + i));
    const shifted = (by: number) => dayKey(new Date(year, monthNumber - 1 + by, 1)).slice(0, 7);

    // One that ends at midnight isn't on the next day.
    const isOn = (entry: Period, from: Date, to: Date) => parseLocal(entry.start) < to && parseLocal(entry.end) > from;
    const onDay = (day: Date) => entries.filter((entry) => isOn(entry, day, new Date(day.getFullYear(), day.getMonth(), day.getDate() + 1)));
    const inMonth = entries.filter((entry) => isOn(entry, first, new Date(year, monthNumber, 1)));

    const entryStyle = 'block w-full rounded bg-blue-50 px-1 text-start text-xs text-blue-900 dark:bg-blue-950 dark:text-blue-200';

    return (
        <section className="rounded-xl border bg-card p-4 shadow-sm">
            <div className="mb-3 flex items-center justify-between">
                <Button variant="ghost" size="icon" onClick={() => onMonth(shifted(-1))} aria-label={t('Previous month')}>
                    <ChevronLeft className="h-5 w-5 rtl:rotate-180" />
                </Button>
                <div className="flex items-center gap-3">
                    <h2 className="text-xl font-semibold">{new Intl.DateTimeFormat(locale, { month: 'long', year: 'numeric' }).format(first)}</h2>
                    {month !== today.slice(0, 7) && (
                        <Button variant="outline" size="sm" onClick={() => onMonth(today.slice(0, 7))}>
                            {t('Today')}
                        </Button>
                    )}
                </div>
                <Button variant="ghost" size="icon" onClick={() => onMonth(shifted(1))} aria-label={t('Next month')}>
                    <ChevronRight className="h-5 w-5 rtl:rotate-180" />
                </Button>
            </div>

            <div className="hidden grid-cols-7 overflow-hidden rounded-lg border text-sm md:grid">
                {weekdayNames(locale, 'short').map((name) => (
                    <div key={name} className="border-b bg-muted px-2 py-1 text-center text-xs font-semibold text-muted-foreground uppercase">
                        {name}
                    </div>
                ))}
                {days.map((day) => {
                    const key = dayKey(day);
                    return (
                        <div key={key} className={`min-h-24 min-w-0 border-e border-b p-1 ${day.getMonth() === monthNumber - 1 ? '' : 'bg-muted/50 text-muted-foreground'}`}>
                            <div className={`mb-1 text-xs ${key === today ? 'inline-flex h-6 w-6 items-center justify-center rounded-full bg-blue-700 font-semibold text-white' : ''}`}>{day.getDate()}</div>
                            <ul className="space-y-1">
                                {onDay(day).map((entry) => {
                                    const starts = entry.start.startsWith(key);
                                    const ends = entry.end.startsWith(key);
                                    const text = (
                                        <>
                                            {/* Neither on the days in the middle of a longer booking. */}
                                            {(starts || ends) && (
                                                <span className="font-semibold">
                                                    {starts ? format.time(entry.start) : '…'} – {ends ? format.time(entry.end) : '…'}
                                                </span>
                                            )}
                                            <span dir="auto" className="block truncate">{entry.label}</span>
                                        </>
                                    );
                                    return (
                                        <li key={entry.id}>
                                            {onSelect ? (
                                                <button type="button" className={`${entryStyle} hover:bg-blue-100 dark:hover:bg-blue-900`} title={entry.label} onClick={() => onSelect(entry.id)}>
                                                    {text}
                                                </button>
                                            ) : (
                                                <div className={entryStyle}>{text}</div>
                                            )}
                                        </li>
                                    );
                                })}
                            </ul>
                        </div>
                    );
                })}
            </div>

            <ul className="divide-y md:hidden">
                {inMonth.length === 0 && <li className="py-6 text-center text-muted-foreground">{emptyText}</li>}
                {inMonth.map((entry) => (
                    <li key={entry.id} className="py-3">
                        {onSelect ? (
                            <button type="button" className="text-start font-semibold text-blue-800 hover:underline dark:text-blue-300" onClick={() => onSelect(entry.id)}>
                                {entry.label}
                            </button>
                        ) : (
                            <span className="font-semibold">{entry.label}</span>
                        )}
                        <div className="text-sm text-muted-foreground">{format.when({ ...entry, all_day: false })}</div>
                    </li>
                ))}
            </ul>
        </section>
    );
}
