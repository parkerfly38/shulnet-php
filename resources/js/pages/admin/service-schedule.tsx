import FlashMessages from '@/components/seating/flash-messages';
import { describeRule, type Service } from '@/components/service-schedule/rules';
import ServiceFormDialog from '@/components/service-schedule/service-form-dialog';
import ScheduleSettingsForm, { type EmailStatus, type ScheduleSettings } from '@/components/service-schedule/settings-form';
import WeekCard, { type Week } from '@/components/service-schedule/week-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';

interface Props {
    today: string;
    week: Week;
    services: Service[];
    calendars: { id: number; name: string }[];
    settings: ScheduleSettings;
    hasLocation: boolean;
    emailReady: boolean;
    email: EmailStatus;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Service Schedule', href: '/admin/service-schedule' },
];
const notice =
    'rounded border border-yellow-300 bg-yellow-50 px-4 py-3 text-yellow-900 dark:border-yellow-900 dark:bg-yellow-900/20 dark:text-yellow-300';

export default function ServiceSchedule({ today, week, services, calendars, settings, hasLocation, emailReady, email }: Readonly<Props>) {
    const { t, locale } = useTranslation();
    // undefined: closed; null: a new service
    const [editing, setEditing] = useState<Service | null | undefined>(undefined);

    const destroy = (service: Service) => {
        if (window.confirm(t('Delete :name? Its coming dates are removed from the calendar, including ones changed by hand.', { name: service.name }))) {
            router.delete(`/admin/service-schedule/services/${service.id}`, { preserveScroll: true });
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Service Schedule')} />
            <div className="max-w-5xl space-y-6 p-4">
                <div>
                    <h1 className="text-2xl font-bold">{t('Service Schedule')}</h1>
                    <p className="text-muted-foreground">
                        {t('Service times worked out from your rules and put on a calendar about three months ahead. Dates you change by hand stay as you left them.')}
                    </p>
                </div>
                <FlashMessages />
                {!settings.calendar_id && <p className={notice}>{t('Choose a calendar below to start putting service times on it.')}</p>}
                {!hasLocation && (
                    <p className={notice}>{t('Times based on sunset and other zmanim need the latitude and longitude in Settings. Fixed times work without them.')}</p>
                )}
                {settings.email_enabled && !emailReady && (
                    <p className={notice}>{t('Email Settings are not filled in, so the weekly email may not reach anyone.')}</p>
                )}

                <WeekCard week={week} today={today} />

                <Card>
                    <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3">
                        <div className="space-y-1.5">
                            <CardTitle>{t('Services')}</CardTitle>
                            <CardDescription>{t('Each service is held once a day at most. Add early and late services separately.')}</CardDescription>
                        </div>
                        <div className="flex gap-2">
                            <Button variant="outline" disabled={!settings.calendar_id} onClick={() => router.post('/admin/service-schedule/generate', {}, { preserveScroll: true })}>
                                {t('Rebuild schedule')}
                            </Button>
                            <Button onClick={() => setEditing(null)}>
                                <Plus className="h-4 w-4" aria-hidden />
                                {t('Add service')}
                            </Button>
                        </div>
                    </CardHeader>
                    <CardContent className="space-y-3 text-sm">
                        {services.length === 0 && <p className="text-muted-foreground">{t('No services yet.')}</p>}
                        {services.map((service) => (
                            <div key={service.id} className="flex flex-wrap items-start justify-between gap-3 rounded-lg border p-3">
                                <div>
                                    <p className="font-medium">
                                        {service.name}
                                        {service.location && <span className="font-normal text-muted-foreground"> · {service.location}</span>}
                                        {!service.active && (
                                            <Badge variant="outline" className="ms-2">
                                                {t('Off')}
                                            </Badge>
                                        )}
                                    </p>
                                    <ul className="mt-1 text-muted-foreground">
                                        {service.rules.map((rule, i) => (
                                            <li key={i}>{describeRule(rule, t, locale)}</li>
                                        ))}
                                    </ul>
                                </div>
                                <div className="flex gap-1">
                                    <Button variant="ghost" size="sm" onClick={() => setEditing(service)}>
                                        {t('Edit')}
                                    </Button>
                                    <Button variant="ghost" size="sm" onClick={() => destroy(service)}>
                                        {t('Delete')}
                                    </Button>
                                </div>
                            </div>
                        ))}
                    </CardContent>
                </Card>

                <ScheduleSettingsForm settings={settings} calendars={calendars} email={email} />
            </div>
            {editing !== undefined && <ServiceFormDialog key={editing?.id ?? 'new'} service={editing} onClose={() => setEditing(undefined)} />}
        </AppLayout>
    );
}
