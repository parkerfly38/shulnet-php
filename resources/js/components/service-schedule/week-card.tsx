import { parseLocal } from '@/components/calendar/format';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import { Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Printer } from 'lucide-react';

interface Named {
    name: string;
    hebrew: string;
}

interface ServiceEntry {
    kind: 'event';
    event_id: number;
    name: string;
    starts_at: string | null;
    location: string | null;
    service_id: number | null;
    service_date: string | null;
    changed: boolean;
}

type Entry = ServiceEntry | { kind: 'candle_lighting' | 'havdalah'; starts_at: string };

/** What App\Services\WorshipSchedule\WeeklySchedule::from() returns, and the dates cancelled in that week. */
export interface Week {
    start: string;
    previous: string;
    next: string;
    days: {
        date: string;
        hebrew_date: string;
        holidays: Named[];
        parsha: Named | null;
        entries: Entry[];
    }[];
    cancelled: { service_id: number; name: string; date: string }[];
}

/** One week of service times, with what can be done to a single date. */
export default function WeekCard({ week, today }: Readonly<{ week: Week; today: string }>) {
    const { t, locale, isRtl } = useTranslation();
    const name = (item: Named) => (locale === 'he' ? item.hebrew : item.name);
    const time = (value: string) => new Intl.DateTimeFormat(locale, { hour: 'numeric', minute: '2-digit' }).format(parseLocal(value.replace(' ', 'T')));
    const date = (value: string) => new Intl.DateTimeFormat(locale, { weekday: 'short', month: 'short', day: 'numeric' }).format(parseLocal(value));
    const [Back, Forward] = isRtl ? [ChevronRight, ChevronLeft] : [ChevronLeft, ChevronRight];

    const act = (action: 'cancel' | 'reset', serviceId: number, day: string) =>
        router.post(`/admin/service-schedule/services/${serviceId}/${action}`, { date: day }, { preserveScroll: true });

    const cancel = (entry: ServiceEntry) => {
        if (entry.service_id && entry.service_date && window.confirm(t('Cancel :name on :date?', { name: entry.name, date: date(entry.service_date) }))) {
            act('cancel', entry.service_id, entry.service_date);
        }
    };

    const timeRow = (label: string, value: string) => (
        <li key={label} className="flex justify-between gap-3 text-muted-foreground italic">
            <span>{label}</span>
            <span>{time(value)}</span>
        </li>
    );

    return (
        <Card>
            <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3">
                <CardTitle>
                    {date(week.start)} – {date(week.days[week.days.length - 1].date)}
                </CardTitle>
                <div className="flex gap-2">
                    <Button asChild variant="outline" size="icon">
                        <Link href={`/admin/service-schedule?week=${week.previous}`} preserveScroll aria-label={t('Previous week')}>
                            <Back className="h-4 w-4" aria-hidden />
                        </Link>
                    </Button>
                    <Button asChild variant="outline" size="icon">
                        <Link href={`/admin/service-schedule?week=${week.next}`} preserveScroll aria-label={t('Next week')}>
                            <Forward className="h-4 w-4" aria-hidden />
                        </Link>
                    </Button>
                    <Button asChild variant="outline">
                        <a href={`/admin/service-schedule/print?week=${week.start}`} target="_blank" rel="noreferrer">
                            <Printer className="h-4 w-4" aria-hidden />
                            {t('Printable sheet')}
                        </a>
                    </Button>
                </div>
            </CardHeader>
            <CardContent className="divide-y text-sm">
                {week.days.map((day) => (
                    <div key={day.date} className="grid gap-2 py-3 sm:grid-cols-[14rem_1fr]">
                        <div>
                            <p className="font-medium">{date(day.date)}</p>
                            <p className="text-xs text-muted-foreground">{day.hebrew_date}</p>
                            {day.parsha && (
                                <p className="text-xs font-medium text-blue-700 dark:text-blue-400">
                                    {t('Parsha')}: {name(day.parsha)}
                                </p>
                            )}
                            {day.holidays.map((holiday) => (
                                <p key={holiday.name} className="text-xs font-medium text-blue-700 dark:text-blue-400">
                                    {name(holiday)}
                                </p>
                            ))}
                        </div>
                        <ul className="space-y-1.5">
                            {day.entries.map((entry) =>
                                entry.kind !== 'event' ? (
                                    timeRow(entry.kind === 'havdalah' ? t('Havdalah') : t('Candle lighting'), entry.starts_at)
                                ) : (
                                    <li key={entry.event_id} className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                                        <span>
                                            {entry.name}
                                            {entry.location && <span className="text-muted-foreground"> · {entry.location}</span>}
                                            {entry.changed && (
                                                <Badge variant="secondary" className="ms-2">
                                                    {t('Changed by hand')}
                                                </Badge>
                                            )}
                                        </span>
                                        <span className="ms-auto flex items-center gap-1">
                                            {day.date >= today && (
                                                <>
                                                    {entry.changed && entry.service_id && entry.service_date && entry.service_date >= today && (
                                                        <Button variant="ghost" size="sm" onClick={() => act('reset', entry.service_id!, entry.service_date!)}>
                                                            {t('Use the rules')}
                                                        </Button>
                                                    )}
                                                    <Button asChild variant="ghost" size="sm">
                                                        <Link href={`/admin/events/${entry.event_id}/edit`}>{t('Edit')}</Link>
                                                    </Button>
                                                    {entry.service_id && entry.service_date && entry.service_date >= today && (
                                                        <Button variant="ghost" size="sm" onClick={() => cancel(entry)}>
                                                            {t('Cancel service')}
                                                        </Button>
                                                    )}
                                                </>
                                            )}
                                            <span className="w-20 text-end font-semibold">{entry.starts_at ? time(entry.starts_at) : t('All day')}</span>
                                        </span>
                                    </li>
                                ),
                            )}
                            {week.cancelled
                                .filter((c) => c.date === day.date)
                                .map((c) => (
                                    <li key={c.service_id} className="flex items-center justify-between gap-3">
                                        <span className="text-muted-foreground line-through">{c.name}</span>
                                        <span className="flex items-center gap-2">
                                            <Badge variant="outline">{t('Cancelled')}</Badge>
                                            {c.date >= today && (
                                                <Button variant="ghost" size="sm" onClick={() => act('reset', c.service_id, c.date)}>
                                                    {t('Restore')}
                                                </Button>
                                            )}
                                        </span>
                                    </li>
                                ))}
                        </ul>
                    </div>
                ))}
            </CardContent>
        </Card>
    );
}
