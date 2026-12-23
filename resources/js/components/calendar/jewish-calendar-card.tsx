import { parseLocal } from '@/components/calendar/format';
import { useTranslation } from '@/hooks/use-translation';
import { Link } from '@inertiajs/react';
import { Flame } from 'lucide-react';

interface Named {
    name: string;
    hebrew: string;
}

/** What App\Services\JewishCalendar\JewishCalendar::summary() returns. */
export interface JewishCalendarSummary {
    date: string;
    hebrew_date: string | null;
    has_location: boolean;
    holidays: Named[];
    candle_lighting: string | null;
    havdalah: string | null;
    zmanim: { key: string; name: string; time: string | null }[] | null;
    shabbat: {
        date: string;
        parsha: Named | null;
        holidays: Named[];
        candle_lighting: string | null;
        havdalah: string | null;
    };
    upcoming_holidays: (Named & { date: string })[];
}

/** Today's zmanim, this week's Shabbat and the next holidays. */
export function JewishCalendarCard({ calendar, canConfigure = false }: Readonly<{ calendar: JewishCalendarSummary; canConfigure?: boolean }>) {
    const { t, locale } = useTranslation();
    const { shabbat } = calendar;

    // Times carry the synagogue's offset; parseLocal drops it, so they show as they are there.
    const time = (value: string | null) =>
        value ? new Intl.DateTimeFormat(locale, { hour: 'numeric', minute: '2-digit' }).format(parseLocal(value)) : '—';
    const date = (value: string) =>
        new Intl.DateTimeFormat(locale, { weekday: 'short', month: 'short', day: 'numeric' }).format(parseLocal(value));
    const name = (item: Named) => (locale === 'he' ? item.hebrew : item.name);
    const row = (label: string, value: string) => (
        <div key={label} className="flex break-inside-avoid justify-between gap-3 py-1">
            <dt className="text-gray-600 dark:text-gray-400">{label}</dt>
            <dd className="font-medium whitespace-nowrap">{value}</dd>
        </div>
    );

    return (
        <section className="rounded-lg border bg-white p-6 dark:bg-black" aria-labelledby="jewish-calendar-title">
            <div className="mb-4 flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="jewish-calendar-title" className="flex items-center gap-2 text-lg font-semibold">
                    <Flame className="h-5 w-5 self-center" aria-hidden />
                    {t('Zmanim and Holidays')}
                </h2>
                <p className="text-sm text-gray-600 dark:text-gray-400">
                    {date(calendar.date)} · {calendar.hebrew_date}
                </p>
            </div>

            <div className="grid gap-6 text-sm md:grid-cols-3">
                <div className="space-y-4">
                    <div>
                        <h3 className="font-semibold">
                            {t('Shabbat')} {shabbat.parsha && name(shabbat.parsha)}
                        </h3>
                        <p className="text-gray-600 dark:text-gray-400">{date(shabbat.date)}</p>
                        {shabbat.holidays.map((holiday) => (
                            <p key={holiday.name}>{name(holiday)}</p>
                        ))}
                        {calendar.has_location && (
                            <dl className="mt-2">
                                {row(t('Candle lighting'), time(shabbat.candle_lighting))}
                                {shabbat.havdalah && row(t('Havdalah'), time(shabbat.havdalah))}
                            </dl>
                        )}
                    </div>

                    <div>
                        <h3 className="font-semibold">{t('Holidays')}</h3>
                        {calendar.holidays.map((holiday) => (
                            <p key={holiday.name} className="font-medium text-blue-700 dark:text-blue-300">
                                {t('Today')}: {name(holiday)}
                            </p>
                        ))}
                        {calendar.date !== shabbat.date && (calendar.candle_lighting || calendar.havdalah) && (
                            <dl>
                                {calendar.candle_lighting && row(t('Candle lighting'), time(calendar.candle_lighting))}
                                {calendar.havdalah && row(t('Havdalah'), time(calendar.havdalah))}
                            </dl>
                        )}
                        <dl className="mt-1">{calendar.upcoming_holidays.map((holiday) => row(name(holiday), date(holiday.date)))}</dl>
                    </div>
                </div>

                <div className="md:col-span-2">
                    <h3 className="font-semibold">{t("Today's zmanim")}</h3>
                    {calendar.zmanim ? (
                        <dl className="gap-8 lg:columns-2">{calendar.zmanim.map((zman) => row(t(zman.name), time(zman.time)))}</dl>
                    ) : (
                        <p className="text-gray-600 dark:text-gray-400">
                            {t("Zmanim appear once the synagogue's latitude and longitude are entered in Settings.")}{' '}
                            {canConfigure && (
                                <Link href="/admin/settings#site_latitude" className="text-blue-600 hover:underline">
                                    {t('Enter the location')}
                                </Link>
                            )}
                        </p>
                    )}
                </div>
            </div>
        </section>
    );
}
