import { useMemo } from 'react';
import { Head, Link } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import EventForm, { CalendarOption, EventFormValues, initialEventValues } from '@/components/events/event-form';
import { useTranslation } from '@/hooks/use-translation';
import { RecurrenceRule } from '@/lib/recurrence';
import { BreadcrumbItem } from '@/types';

type EditableEvent = Partial<Omit<EventFormValues, 'maxrsvp' | 'max_guests'>> & {
    id: number;
    title: string;
    maxrsvp: number | null;
    max_guests: number | null;
    is_exception: boolean;
    from_service_schedule: boolean;
    series: (RecurrenceRule & { occurrences: number }) | null;
};

interface EventEditProps {
    event: EditableEvent;
    calendars: CalendarOption[];
}

export default function EventEdit({ event, calendars }: EventEditProps) {
    const { t } = useTranslation();
    const breadcrumbs: BreadcrumbItem[] = useMemo(
        () => [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Events', href: '/admin/events' },
            { title: `Edit ${event.title}`, href: `/admin/events/${event.id}/edit` },
        ],
        [event.title, event.id],
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Edit ${event.title}`} />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <div>
                    <h1 className="text-2xl font-bold text-gray-900 dark:text-gray-100">{t('Edit Event')}</h1>
                    <p className="text-gray-600 dark:text-gray-400">{t('Update event details')}</p>
                </div>

                {event.from_service_schedule && (
                    <p className="text-sm text-amber-700 dark:text-amber-400">
                        {t('This time comes from the service schedule. Saving a change here affects only this date, and the schedule will leave it as you set it.')}{' '}
                        <Link href="/admin/service-schedule" className="underline">
                            {t('Service Schedule')}
                        </Link>
                    </p>
                )}

                <EventForm
                    calendars={calendars}
                    initial={initialEventValues(event)}
                    action={{ method: 'put', url: `/admin/events/${event.id}` }}
                    series={event.series ? { occurrences: event.series.occurrences, is_exception: event.is_exception } : null}
                    submitLabel={t('Update Event')}
                />
            </div>
        </AppLayout>
    );
}
