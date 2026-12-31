import Field from '@/components/bookings/field';
import MonthCalendar from '@/components/bookings/month-calendar';
import TimeFields from '@/components/bookings/time-fields';
import { type InvoiceLink, type Period } from '@/components/bookings/types';
import { useEventFormat } from '@/components/calendar/format';
import { useMoney } from '@/components/fundraising/shared';
import FlashMessages from '@/components/seating/flash-messages';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { type FormEvent, useState } from 'react';

interface Booking extends Period {
    id: number;
    title: string;
    resource: string;
    member: string | null;
    fee: string;
    notes: string | null;
    office_note: string | null;
    invoice: InvoiceLink | null;
}

interface BookingRequest extends Booking {
    /** The approved booking in the way, if any. */
    clash: string | null;
    also_requested: number;
}

interface Resource {
    id: number;
    name: string;
    fee: string;
    gl_account_id: number | null;
}

interface Props {
    resources: Resource[];
    selected: number | null;
    month: string;
    today: string;
    bookings: Booking[];
    requests: BookingRequest[];
    members: { id: number; name: string }[];
    canSeeInvoices: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Bookings', href: '/admin/bookings' }];
const SELECT = 'h-9 w-full rounded-md border border-input bg-background px-3 text-sm';

/** Closes a dialog unless the server refused, in which case it says why and keeps what was typed. */
function closeUnlessRefused(onDone: () => void) {
    return (page: { props: Record<string, unknown> }) => {
        const { error } = (page.props.flash ?? {}) as { error?: string | null };
        if (error) alert(error);
        else onDone();
    };
}

export default function Bookings({ resources, selected, month, today, bookings, requests, members, canSeeInvoices }: Readonly<Props>) {
    const { t } = useTranslation();
    const [adding, setAdding] = useState(false);
    const [openId, setOpenId] = useState<number | null>(null);
    const open = bookings.find((booking) => booking.id === openId);

    const show = (params: { resource?: number | null; month?: string }) => {
        const resource = params.resource === undefined ? selected : params.resource;
        router.get('/admin/bookings', { ...(resource ? { resource } : {}), month: params.month ?? month }, { preserveScroll: true, preserveState: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Bookings')} />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">{t('Bookings')}</h1>
                        <p className="mt-1 text-muted-foreground">{t('Rooms and items that members reserve. Only staff see this calendar.')}</p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline">
                            <Link href="/admin/bookings/resources">{t('Rooms and Items')}</Link>
                        </Button>
                        {resources.length > 0 && (
                            <Button onClick={() => setAdding(true)}>
                                <Plus className="me-2 h-4 w-4" />
                                {t('New booking')}
                            </Button>
                        )}
                    </div>
                </div>
                <FlashMessages />

                {requests.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Requests to answer: :count', { count: requests.length })}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <ul className="divide-y">
                                {requests.map((request) => (
                                    <RequestRow key={request.id} request={request} />
                                ))}
                            </ul>
                        </CardContent>
                    </Card>
                )}

                <div className="max-w-xs">
                    <select aria-label={t('Rooms and Items')} value={selected ?? ''} onChange={(e) => show({ resource: e.target.value ? Number(e.target.value) : null })} className={SELECT}>
                        <option value="">{t('All rooms and items')}</option>
                        {resources.map((resource) => (
                            <option key={resource.id} value={resource.id}>
                                {resource.name}
                            </option>
                        ))}
                    </select>
                </div>
                <MonthCalendar
                    month={month}
                    today={today}
                    entries={bookings.map((booking) => ({ ...booking, label: selected ? booking.title : `${booking.resource}: ${booking.title}` }))}
                    emptyText={t('No bookings this month.')}
                    onMonth={(to) => show({ month: to })}
                    onSelect={setOpenId}
                />
            </div>

            <Dialog open={adding} onOpenChange={setAdding}>
                <DialogContent className="max-h-[90vh] overflow-y-auto">
                    <NewBooking resources={resources} members={members} initial={selected} onDone={() => setAdding(false)} />
                </DialogContent>
            </Dialog>
            <Dialog open={open !== undefined} onOpenChange={(on) => !on && setOpenId(null)}>
                <DialogContent aria-describedby={undefined}>{open && <Details booking={open} canSeeInvoices={canSeeInvoices} onDone={() => setOpenId(null)} />}</DialogContent>
            </Dialog>
        </AppLayout>
    );
}

function RequestRow({ request }: Readonly<{ request: BookingRequest }>) {
    const { t } = useTranslation();
    const format = useEventFormat();
    const { data, setData, post, processing, errors } = useForm({ fee: request.fee, office_note: '' });
    const answer = (decision: 'approve' | 'decline') => post(`/admin/bookings/${request.id}/${decision}`, { preserveScroll: true });

    return (
        <li className="grid gap-4 py-4 first:pt-0 last:pb-0 lg:grid-cols-2">
            <div className="space-y-1 text-sm">
                <p className="text-base font-semibold">
                    <bdi>{request.resource}</bdi> · <bdi>{request.title}</bdi>
                </p>
                <p>{format.when({ ...request, all_day: false })}</p>
                <p className="text-muted-foreground">{request.member}</p>
                {request.notes && <p className="whitespace-pre-line">{request.notes}</p>}
                {request.clash && <p className="font-medium text-red-700 dark:text-red-400">{t('Already booked for ":title", so this can\'t be approved.', { title: request.clash })}</p>}
                {request.also_requested > 0 && <p className="font-medium text-amber-700 dark:text-amber-400">{t('Other requests for this time: :count', { count: request.also_requested })}</p>}
            </div>
            <div className="space-y-3">
                <div className="grid gap-3 sm:grid-cols-[8rem_1fr]">
                    <Field id={`fee-${request.id}`} label={t('Fee')} error={errors.fee}>
                        <Input id={`fee-${request.id}`} type="number" min="0" step="0.01" value={data.fee} onChange={(e) => setData('fee', e.target.value)} />
                    </Field>
                    <Field id={`note-${request.id}`} label={t('Message to the member (optional)')} error={errors.office_note}>
                        <Input id={`note-${request.id}`} maxLength={2000} value={data.office_note} onChange={(e) => setData('office_note', e.target.value)} />
                    </Field>
                </div>
                <div className="flex gap-2">
                    <Button disabled={processing || request.clash !== null} onClick={() => answer('approve')}>
                        {t('Approve')}
                    </Button>
                    <Button variant="outline" disabled={processing} onClick={() => answer('decline')}>
                        {t('Decline')}
                    </Button>
                </div>
            </div>
        </li>
    );
}

function NewBooking({ resources, members, initial, onDone }: Readonly<{ resources: Resource[]; members: Props['members']; initial: number | null; onDone: () => void }>) {
    const { t } = useTranslation();
    const { data, setData, post, processing, errors } = useForm({
        bookable_resource_id: initial,
        member_id: null as number | null,
        title: '',
        starts_at: '',
        ends_at: '',
        notes: '',
        fee: '0',
    });

    // The usual fee applies to members, not to the synagogue's own use.
    const usualFee = (resourceId: number | null, memberId: number | null) => (memberId && resources.find((resource) => resource.id === resourceId)?.fee) || '0';

    const submit = (e: FormEvent) => {
        e.preventDefault();
        post('/admin/bookings', { preserveScroll: true, onSuccess: closeUnlessRefused(onDone) });
    };

    return (
        <form onSubmit={submit} className="space-y-4">
            <DialogHeader>
                <DialogTitle>{t('New booking')}</DialogTitle>
                <DialogDescription>{t('Approved at once. The available hours and limits for members don\'t apply.')}</DialogDescription>
            </DialogHeader>
            <Field id="bookable_resource_id" label={t('Room or item')} error={errors.bookable_resource_id}>
                <select
                    id="bookable_resource_id"
                    required
                    className={SELECT}
                    value={data.bookable_resource_id ?? ''}
                    onChange={(e) => setData({ ...data, bookable_resource_id: Number(e.target.value), fee: usualFee(Number(e.target.value), data.member_id) })}
                >
                    <option value="" disabled>
                        {t('Choose a room or item')}
                    </option>
                    {resources.map((resource) => (
                        <option key={resource.id} value={resource.id}>
                            {resource.name}
                        </option>
                    ))}
                </select>
            </Field>
            <Field id="title" label={t('What for?')} error={errors.title}>
                <Input id="title" required maxLength={255} value={data.title} onChange={(e) => setData('title', e.target.value)} />
            </Field>
            <TimeFields value={data} onChange={(times) => setData({ ...data, ...times })} errors={errors} />
            <Field id="member_id" label={t('Member')} error={errors.member_id}>
                <select
                    id="member_id"
                    className={SELECT}
                    value={data.member_id ?? ''}
                    onChange={(e) => {
                        const id = e.target.value ? Number(e.target.value) : null;
                        setData({ ...data, member_id: id, fee: usualFee(data.bookable_resource_id, id) });
                    }}
                >
                    <option value="">{t('None, for the synagogue')}</option>
                    {members.map((member) => (
                        <option key={member.id} value={member.id}>
                            {member.name}
                        </option>
                    ))}
                </select>
            </Field>
            {data.member_id && (
                <Field id="new-fee" label={t('Fee')} hint={t('Invoiced to the member now. 0 for no fee.')} error={errors.fee}>
                    <Input id="new-fee" type="number" required min="0" step="0.01" className="w-36" value={data.fee} onChange={(e) => setData('fee', e.target.value)} />
                </Field>
            )}
            <Field id="notes" label={t('Notes (optional)')} error={errors.notes}>
                <Textarea id="notes" maxLength={2000} value={data.notes} onChange={(e) => setData('notes', e.target.value)} />
            </Field>
            <DialogFooter>
                <Button type="button" variant="outline" onClick={onDone}>
                    {t('Cancel')}
                </Button>
                <Button type="submit" disabled={processing}>
                    {t('Book')}
                </Button>
            </DialogFooter>
        </form>
    );
}

function Details({ booking, canSeeInvoices, onDone }: Readonly<{ booking: Booking; canSeeInvoices: boolean; onDone: () => void }>) {
    const { t } = useTranslation();
    const format = useEventFormat();
    const money = useMoney();

    const cancel = () => {
        if (confirm(t('Cancel this booking? An unpaid fee is taken off its invoice.'))) {
            router.post(`/admin/bookings/${booking.id}/cancel`, {}, { preserveScroll: true, onSuccess: closeUnlessRefused(onDone) });
        }
    };

    return (
        <>
            <DialogHeader>
                <DialogTitle>{booking.title}</DialogTitle>
            </DialogHeader>
            <div className="space-y-1 text-sm">
                <p className="font-semibold">{booking.resource}</p>
                <p>{format.when({ ...booking, all_day: false })}</p>
                <p>{booking.member ?? t('For the synagogue')}</p>
                {Number(booking.fee) > 0 && (
                    <p>
                        {t('Fee')}: {money(booking.fee)}
                        {booking.invoice && (
                            <>
                                {' · '}
                                {canSeeInvoices ? (
                                    <Link href={`/admin/invoices/${booking.invoice.id}`} className="text-blue-700 hover:underline dark:text-blue-400">
                                        {booking.invoice.invoice_number}
                                    </Link>
                                ) : (
                                    booking.invoice.invoice_number
                                )}{' '}
                                ({t(booking.invoice.status)})
                            </>
                        )}
                    </p>
                )}
                {booking.notes && <p className="whitespace-pre-line text-muted-foreground">{booking.notes}</p>}
                {booking.office_note && <p className="whitespace-pre-line text-muted-foreground">{booking.office_note}</p>}
            </div>
            <DialogFooter>
                <Button variant="destructive" onClick={cancel}>
                    {t('Cancel booking')}
                </Button>
            </DialogFooter>
        </>
    );
}
