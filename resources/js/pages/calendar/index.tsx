import { useMemo } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { CalendarDays, ChevronLeft, ChevronRight, Lock, MapPin, Rss } from 'lucide-react';
import { useTranslation } from '@/hooks/use-translation';
import { Button } from '@/components/ui/button';
import { parseLocal, PublicEvent, useEventFormat } from '@/components/calendar/format';

interface CalendarOption {
    name: string;
    slug: string;
    description: string | null;
    members_only: boolean;
    feed: string | null;
}

interface Props {
    calendars: CalendarOption[];
    selected: string | null;
    month: string; // Y-m
    today: string; // Y-m-d
    monthEvents: PublicEvent[];
    upcoming: PublicEvent[];
    /** The signed-in member's own dates, which nobody else sees. */
    personalDates: { key: string; date: string; title: string }[];
    memberPortal: string | null;
}

function ymd(d: Date) {
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

export default function PublicCalendar({ calendars, selected, month, today, monthEvents, upcoming, personalDates, memberPortal }: Props) {
    const { t, locale } = useTranslation();
    const fmt = useEventFormat();
    const { organization } = usePage().props as unknown as { organization?: { name: string } };
    const current = calendars.find((c) => c.slug === selected) ?? null;

    const [year, monthIndex] = month.split('-').map(Number);
    const first = new Date(year, monthIndex - 1, 1);
    const monthLabel = new Intl.DateTimeFormat(locale, { month: 'long', year: 'numeric' }).format(first);
    const shift = (n: number) => {
        const d = new Date(year, monthIndex - 1 + n, 1);
        return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
    };
    const go = (params: { calendar?: string | null; month?: string }) => {
        const query: Record<string, string> = {};
        const cal = params.calendar !== undefined ? params.calendar : selected;
        if (cal) query.calendar = cal;
        query.month = params.month ?? month;
        router.get('/calendar', query, { preserveScroll: true });
    };

    // Six weeks starting on the Sunday on or before the 1st.
    const days = useMemo(() => {
        const start = new Date(year, monthIndex - 1, 1 - first.getDay());
        return Array.from({ length: 42 }, (_, i) => new Date(start.getFullYear(), start.getMonth(), start.getDate() + i));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [month]);

    const byDay = useMemo(() => {
        const map: Record<string, PublicEvent[]> = {};
        for (const e of monthEvents) {
            const start = parseLocal(e.start);
            const end = e.end ? parseLocal(e.end) : start;
            // Multi-day events appear on each day they cover.
            for (let d = new Date(start.getFullYear(), start.getMonth(), start.getDate()); d <= end; d.setDate(d.getDate() + 1)) {
                (map[ymd(d)] ??= []).push(e);
                if (Object.keys(map).length > 400) break;
            }
        }
        return map;
    }, [monthEvents]);

    const weekdayNames = useMemo(() => {
        const f = new Intl.DateTimeFormat(locale, { weekday: 'short' });
        return Array.from({ length: 7 }, (_, i) => f.format(new Date(2024, 0, 7 + i)));
    }, [locale]);

    return (
        <div className="min-h-screen bg-gradient-to-b from-blue-50 to-white text-gray-900 dark:from-gray-950 dark:to-gray-900 dark:text-gray-100">
            <Head title={current ? current.name : t('Calendar')} />
            <header className="mx-auto max-w-6xl px-4 pt-8 text-sm font-medium text-blue-800 dark:text-blue-300">{organization?.name}</header>
            <main className="mx-auto max-w-6xl space-y-6 px-4 py-6">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="flex items-center gap-2 text-4xl font-bold tracking-tight">
                            <CalendarDays className="h-8 w-8 text-blue-700" />
                            {current ? current.name : t('Calendar')}
                        </h1>
                        {current?.description && <p className="mt-2 max-w-2xl text-lg text-muted-foreground">{current.description}</p>}
                    </div>
                    <div className="flex flex-col items-end gap-1 text-sm">
                        {current?.feed && (
                            <a href={current.feed.replace(/^https?:/, 'webcal:')} className="inline-flex items-center gap-1 text-blue-700 hover:underline dark:text-blue-400">
                                <Rss className="h-4 w-4" />
                                {t('Subscribe in your calendar app')}
                            </a>
                        )}
                        {memberPortal && (
                            <Link href={memberPortal} className="text-blue-700 hover:underline dark:text-blue-400">
                                {t('Your private calendar feed is on your events page')}
                            </Link>
                        )}
                    </div>
                </div>

                {calendars.length > 1 && (
                    <nav className="flex flex-wrap gap-2" aria-label={t('Calendars')}>
                        <button type="button" onClick={() => go({ calendar: null })} className={`rounded-full border px-3 py-1 text-sm ${!selected ? 'border-blue-700 bg-blue-700 text-white' : 'bg-white hover:border-blue-400 dark:bg-gray-900'}`}>
                            {t('All calendars')}
                        </button>
                        {calendars.map((c) => (
                            <button
                                type="button"
                                key={c.slug}
                                onClick={() => go({ calendar: c.slug })}
                                className={`inline-flex items-center gap-1 rounded-full border px-3 py-1 text-sm ${selected === c.slug ? 'border-blue-700 bg-blue-700 text-white' : 'bg-white hover:border-blue-400 dark:bg-gray-900'}`}
                            >
                                {c.members_only && <Lock className="h-3 w-3" />}
                                {c.name}
                            </button>
                        ))}
                    </nav>
                )}

                <div className="grid gap-6 lg:grid-cols-[1fr_320px]">
                    <section className="rounded-2xl border bg-white p-4 shadow-sm dark:bg-gray-900">
                        <div className="mb-3 flex items-center justify-between">
                            <Button variant="ghost" size="icon" onClick={() => go({ month: shift(-1) })} aria-label={t('Previous month')}>
                                <ChevronLeft className="h-5 w-5 rtl:rotate-180" />
                            </Button>
                            <div className="flex items-center gap-3">
                                <h2 className="text-xl font-semibold">{monthLabel}</h2>
                                {month !== today.slice(0, 7) && (
                                    <Button variant="outline" size="sm" onClick={() => go({ month: today.slice(0, 7) })}>
                                        {t('Today')}
                                    </Button>
                                )}
                            </div>
                            <Button variant="ghost" size="icon" onClick={() => go({ month: shift(1) })} aria-label={t('Next month')}>
                                <ChevronRight className="h-5 w-5 rtl:rotate-180" />
                            </Button>
                        </div>

                        {/* Month grid on wider screens */}
                        <div className="hidden grid-cols-7 overflow-hidden rounded-lg border text-sm md:grid">
                            {weekdayNames.map((w) => (
                                <div key={w} className="border-b bg-gray-50 px-2 py-1 text-center text-xs font-semibold uppercase text-muted-foreground dark:bg-gray-800">
                                    {w}
                                </div>
                            ))}
                            {days.map((d) => {
                                const key = ymd(d);
                                const inMonth = d.getMonth() === monthIndex - 1;
                                const events = byDay[key] ?? [];
                                const own = personalDates.filter((p) => p.date === key);
                                return (
                                    <div key={key} className={`min-h-24 border-b border-e p-1 ${inMonth ? '' : 'bg-gray-50 text-muted-foreground dark:bg-gray-950'}`}>
                                        <div className={`mb-1 text-xs ${key === today ? 'inline-flex h-6 w-6 items-center justify-center rounded-full bg-blue-700 font-semibold text-white' : ''}`}>{d.getDate()}</div>
                                        <ul className="space-y-1">
                                            {own.map((p) => (
                                                <li key={p.key}>
                                                    <Link href="/member/my-dates" className="block truncate rounded bg-purple-50 px-1 text-xs text-purple-900 hover:bg-purple-100 dark:bg-purple-950 dark:text-purple-200" title={p.title}>
                                                        {p.title}
                                                    </Link>
                                                </li>
                                            ))}
                                            {events.slice(0, 3).map((e) => (
                                                <li key={e.id}>
                                                    <Link href={e.url} className="block truncate rounded bg-blue-50 px-1 text-xs text-blue-900 hover:bg-blue-100 dark:bg-blue-950 dark:text-blue-200" title={e.name}>
                                                        {!e.all_day && ymd(parseLocal(e.start)) === key && <span className="font-semibold">{fmt.time(e.start)} </span>}
                                                        {e.name}
                                                    </Link>
                                                </li>
                                            ))}
                                            {events.length > 3 && <li className="text-xs text-muted-foreground">{t('+:count more', { count: events.length - 3 })}</li>}
                                        </ul>
                                    </div>
                                );
                            })}
                        </div>

                        {personalDates.length > 0 && <p className="mt-2 hidden text-xs text-muted-foreground md:block">{t('Dates in purple are your own. Only you see them.')}</p>}

                        {/* Lists on small screens */}
                        {personalDates.some((p) => p.date.startsWith(month)) && (
                            <div className="mb-2 rounded-lg bg-purple-50 p-3 text-sm text-purple-900 md:hidden dark:bg-purple-950 dark:text-purple-200">
                                <h3 className="font-semibold">{t('My Dates')}</h3>
                                <ul>
                                    {personalDates
                                        .filter((p) => p.date.startsWith(month))
                                        .map((p) => (
                                            <li key={p.key}>
                                                {fmt.when({ start: p.date, end: null, all_day: true })} · {p.title}
                                            </li>
                                        ))}
                                </ul>
                            </div>
                        )}
                        <ul className="divide-y md:hidden">
                            {monthEvents.length === 0 && <li className="py-6 text-center text-muted-foreground">{t('No events this month.')}</li>}
                            {monthEvents
                                .filter((e) => parseLocal(e.start).getMonth() === monthIndex - 1)
                                .map((e) => (
                                    <li key={e.id} className="py-3">
                                        <Link href={e.url} className="font-semibold text-blue-800 hover:underline dark:text-blue-300">
                                            {e.name}
                                        </Link>
                                        <div className="text-sm text-muted-foreground">{fmt.when(e)}</div>
                                    </li>
                                ))}
                        </ul>
                    </section>

                    <aside className="rounded-2xl border bg-white p-5 shadow-sm dark:bg-gray-900">
                        <h2 className="mb-3 text-lg font-semibold">{t('Upcoming events')}</h2>
                        {upcoming.length === 0 ? (
                            <p className="text-sm text-muted-foreground">{t('No upcoming events.')}</p>
                        ) : (
                            <ul className="space-y-4">
                                {upcoming.map((e) => (
                                    <li key={e.id}>
                                        <Link href={e.url} className="font-semibold text-blue-800 hover:underline dark:text-blue-300">
                                            {e.name}
                                        </Link>
                                        <div className="text-sm text-muted-foreground">{fmt.when(e)}</div>
                                        {e.location && (
                                            <div className="flex items-center gap-1 text-sm text-muted-foreground">
                                                <MapPin className="h-3 w-3" />
                                                {e.location}
                                            </div>
                                        )}
                                        {e.registration && <div className="mt-1 text-xs font-medium text-green-700 dark:text-green-400">{t('Registration')}</div>}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </aside>
                </div>
            </main>
        </div>
    );
}
