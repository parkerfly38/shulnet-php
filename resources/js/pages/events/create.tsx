import { Head } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import EventForm, { CalendarOption, initialEventValues } from '@/components/events/event-form';
import { useTranslation } from '@/hooks/use-translation';
import { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Events', href: '/admin/events' },
    { title: 'Create Event', href: '/admin/events/create' },
];

interface EventCreateProps {
    calendars: CalendarOption[];
    selectedCalendar?: string;
}

export default function EventCreate({ calendars, selectedCalendar }: EventCreateProps) {
    const { t } = useTranslation();

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Create Event')} />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <div>
                    <h1 className="text-2xl font-bold text-gray-900 dark:text-gray-100">{t('Create Event')}</h1>
                    <p className="text-gray-600 dark:text-gray-400">{t('Add a new event to a calendar')}</p>
                </div>

                <EventForm
                    calendars={calendars}
                    initial={initialEventValues(undefined, selectedCalendar ?? '')}
                    action={{ method: 'post', url: '/admin/events' }}
                    submitLabel={t('Create Event')}
                />
            </div>
        </AppLayout>
    );
}
