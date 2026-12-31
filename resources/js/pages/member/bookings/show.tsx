import Field from '@/components/bookings/field';
import MonthCalendar from '@/components/bookings/month-calendar';
import TimeFields from '@/components/bookings/time-fields';
import { type Period, type ResourceKind, weekdayNames, type WeeklyHours } from '@/components/bookings/types';
import { useEventFormat } from '@/components/calendar/format';
import { useMoney } from '@/components/fundraising/shared';
import FlashMessages from '@/components/seating/flash-messages';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface Resource {
    id: number;
    name: string;
    kind: ResourceKind;
    description: string | null;
    weekly_hours: WeeklyHours;
    notice_days: number;
    advance_days: number | null;
    max_hours: number | null;
    buffer_minutes: number;
    allows_overnight: boolean;
    fee: string;
}

interface Props {
    resource: Resource;
    canRequest: boolean;
    month: string;
    today: string;
    /** The title is there only for the member's own. */
    booked: (Period & { id: number; title: string | null })[];
}

export default function RequestBooking({ resource, canRequest, month, today, booked }: Readonly<Props>) {
    const { t } = useTranslation();
    const { data, setData, post, processing, errors } = useForm({ title: '', starts_at: '', ends_at: '', notes: '' });
    const url = `/member/bookings/${resource.id}`;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'My Dashboard', href: '/member/dashboard' },
        { title: 'Book a Room or Item', href: '/member/bookings' },
        { title: resource.name, href: url },
    ];

    const submit = (e: FormEvent) => {
        e.preventDefault();
        post(url, { preserveState: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={resource.name} />
            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">{resource.name}</h1>
                    {resource.description && <p className="mt-1 max-w-3xl whitespace-pre-line text-muted-foreground">{resource.description}</p>}
                </div>
                <FlashMessages />

                <div className="grid items-start gap-4 xl:grid-cols-[1fr_24rem]">
                    <MonthCalendar
                        month={month}
                        today={today}
                        entries={booked.map((booking) => ({ ...booking, label: booking.title ?? t('Booked') }))}
                        emptyText={t('No bookings this month.')}
                        onMonth={(to) => router.get(url, { month: to }, { preserveScroll: true, preserveState: true })}
                    />

                    <div className="space-y-4">
                        <Rules resource={resource} />
                        {canRequest ? (
                            <Card>
                                <CardHeader>
                                    <CardTitle>{t('Ask for a time')}</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <form onSubmit={submit} className="space-y-4">
                                        <TimeFields value={data} onChange={(times) => setData({ ...data, ...times })} errors={errors} />
                                        <Field id="title" label={t('What for?')} error={errors.title}>
                                            <Input id="title" required maxLength={255} value={data.title} onChange={(e) => setData('title', e.target.value)} />
                                        </Field>
                                        <Field id="notes" label={t('Notes for the office (optional)')} error={errors.notes}>
                                            <Textarea id="notes" maxLength={2000} value={data.notes} onChange={(e) => setData('notes', e.target.value)} />
                                        </Field>
                                        <Button type="submit" disabled={processing}>
                                            {t('Send request')}
                                        </Button>
                                    </form>
                                </CardContent>
                            </Card>
                        ) : (
                            <p className="rounded-lg border p-4 text-sm">{t("You can't request this. Please contact the office.")}</p>
                        )}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}

function Rules({ resource }: Readonly<{ resource: Resource }>) {
    const { t, locale } = useTranslation();
    const format = useEventFormat();
    const money = useMoney();
    const time = (value: string) => format.time(`2024-01-01T${value}`);

    const limits = [
        Number(resource.fee) > 0 ? t('Fee: :amount, invoiced once approved', { amount: money(resource.fee) }) : t('No fee'),
        resource.notice_days > 0 && t('Ask at least :count days ahead', { count: resource.notice_days }),
        resource.advance_days && t('Ask at most :count days ahead', { count: resource.advance_days }),
        resource.max_hours && t('At most :count hours', { count: resource.max_hours }),
        resource.buffer_minutes > 0 && t(':count minutes are kept free between bookings', { count: resource.buffer_minutes }),
        resource.allows_overnight ? t('Can be booked for more than one day. Start and end in the hours above.') : t('Starts and ends on the same day'),
    ].filter(Boolean);

    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('Available hours')}</CardTitle>
            </CardHeader>
            <CardContent className="space-y-3 text-sm">
                <dl className="space-y-1">
                    {weekdayNames(locale, 'long').map((name, day) => {
                        const hours = resource.weekly_hours[day];
                        return (
                            <div key={name} className="flex justify-between gap-4">
                                <dt>{name}</dt>
                                <dd className="text-muted-foreground">{hours ? `${time(hours.from)} – ${time(hours.to)}` : t('Closed')}</dd>
                            </div>
                        );
                    })}
                </dl>
                <ul className="list-disc space-y-1 ps-5 text-muted-foreground">
                    {limits.map((limit) => (
                        <li key={String(limit)}>{limit}</li>
                    ))}
                </ul>
            </CardContent>
        </Card>
    );
}
