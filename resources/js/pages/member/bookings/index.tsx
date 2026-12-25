import { type InvoiceLink, KIND_LABELS, type Period, type ResourceKind } from '@/components/bookings/types';
import { useEventFormat } from '@/components/calendar/format';
import { useMoney } from '@/components/fundraising/shared';
import FlashMessages from '@/components/seating/flash-messages';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { DoorOpen } from 'lucide-react';

interface MyBooking extends Period {
    id: number;
    title: string;
    resource: string;
    status: 'pending' | 'approved' | 'declined';
    fee: string;
    office_note: string | null;
    invoice: InvoiceLink | null;
    can_cancel: boolean;
}

interface Props {
    resources: { id: number; name: string; kind: ResourceKind; description: string | null; fee: string }[];
    mine: MyBooking[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'My Dashboard', href: '/member/dashboard' },
    { title: 'Book a Room or Item', href: '/member/bookings' },
];

const STATUS_LABELS = { pending: 'Waiting for the office', approved: 'Approved', declined: 'Declined' };

export default function MemberBookings({ resources, mine }: Readonly<Props>) {
    const { t } = useTranslation();
    const format = useEventFormat();
    const money = useMoney();

    const cancel = (booking: MyBooking) => {
        if (confirm(t('Cancel your booking of :name?', { name: booking.resource }))) router.delete(`/member/bookings/${booking.id}`, { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Book a Room or Item')} />
            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">{t('Book a Room or Item')}</h1>
                    <p className="mt-1 text-muted-foreground">{t('Choose what you need and ask for a time. The office approves each request.')}</p>
                </div>
                <FlashMessages />

                {mine.length > 0 && (
                    <section className="space-y-2">
                        <h2 className="text-xl font-semibold">{t('My bookings')}</h2>
                        <ul className="divide-y rounded-lg border">
                            {mine.map((booking) => (
                                <li key={booking.id} className="flex flex-wrap items-start justify-between gap-3 p-4">
                                    <div className="min-w-0 text-sm">
                                        <div className="flex flex-wrap items-center gap-2 text-base">
                                            <bdi className="font-semibold">{booking.resource}</bdi>
                                            <Badge variant={booking.status === 'approved' ? 'default' : 'secondary'}>{t(STATUS_LABELS[booking.status])}</Badge>
                                        </div>
                                        <p>{format.when({ ...booking, all_day: false })}</p>
                                        <p className="text-muted-foreground">
                                            <bdi>{booking.title}</bdi>
                                            {Number(booking.fee) > 0 && ` · ${money(booking.fee)}`}
                                        </p>
                                        {booking.office_note && <p className="mt-1 whitespace-pre-line">{booking.office_note}</p>}
                                    </div>
                                    <div className="flex gap-2">
                                        {booking.invoice && booking.invoice.status !== 'cancelled' && (
                                            <Button asChild variant="outline" size="sm">
                                                <Link href={`/member/invoices/${booking.invoice.id}`}>{t('View Invoice')}</Link>
                                            </Button>
                                        )}
                                        {booking.can_cancel && (
                                            <Button variant="outline" size="sm" onClick={() => cancel(booking)}>
                                                {t('Cancel booking')}
                                            </Button>
                                        )}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {resources.length === 0 ? (
                    <Card>
                        <CardContent className="flex flex-col items-center gap-3 py-12 text-center">
                            <DoorOpen className="h-10 w-10 text-muted-foreground" />
                            <p className="text-muted-foreground">{t('Nothing can be booked right now.')}</p>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {resources.map((resource) => (
                            <Card key={resource.id}>
                                <CardHeader>
                                    <CardTitle className="flex items-center justify-between gap-2">
                                        <bdi>{resource.name}</bdi>
                                        <Badge variant="outline">{t(KIND_LABELS[resource.kind])}</Badge>
                                    </CardTitle>
                                    {resource.description && <CardDescription className="line-clamp-3 whitespace-pre-line">{resource.description}</CardDescription>}
                                </CardHeader>
                                <CardContent className="mt-auto flex flex-wrap items-center justify-between gap-2">
                                    <span className="text-sm text-muted-foreground">{Number(resource.fee) > 0 ? t('Fee: :amount', { amount: money(resource.fee) }) : t('No fee')}</span>
                                    <Button asChild>
                                        <Link href={`/member/bookings/${resource.id}`}>{t('See times and request')}</Link>
                                    </Button>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
