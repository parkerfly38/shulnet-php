import CampaignStatus from '@/components/purim-baskets/campaign-status';
import OrderFields from '@/components/purim-baskets/order-fields';
import { type Campaign, formatDay, type OrderDraft, type Person } from '@/components/purim-baskets/types';
import FlashMessages from '@/components/seating/flash-messages';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency } from '@/lib/utils';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Edit, Plus, Printer, Trash2 } from 'lucide-react';
import { type FormEvent, useState } from 'react';

interface Order extends OrderDraft {
    id: number;
    member_id: number;
    member: string;
    chosen: number;
    returned: number;
    total: number;
    invoice: { id: number; invoice_number: string; status: string } | null;
}

interface Props {
    campaign: Campaign & { is_open: boolean; description: string | null; gl_account: string | null };
    orders: Order[];
    /** Who can get a basket. */
    people: Person[];
    /** Who can send one. */
    senders: Person[];
    canSeeInvoices: boolean;
}

export default function PurimBasketsShow({ campaign, orders, people, senders, canSeeInvoices }: Readonly<Props>) {
    const { t, locale } = useTranslation();
    const { currency } = usePage<SharedData>().props;
    const [editing, setEditing] = useState<Order | 'new' | null>(null);
    const url = `/admin/purim-baskets/${campaign.id}`;
    const total = orders.reduce((sum, order) => sum + order.total, 0);
    const money = (amount: number | string) => formatCurrency(amount, currency);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Dashboard', href: '/dashboard' },
        { title: 'Purim Baskets', href: '/admin/purim-baskets' },
        { title: campaign.name, href: url },
    ];

    const close = () => {
        if (confirm(t('Close ordering and invoice :count senders, :total in all? Baskets sent in return are included.', {
            count: orders.filter((order) => order.total > 0).length, total: money(total),
        }))) router.post(`${url}/close`, {}, { preserveScroll: true });
    };
    const reopen = () => {
        if (confirm(t('Reopen this campaign? Its invoices are cancelled, and new ones are made when you close it again.'))) {
            router.post(`${url}/reopen`, {}, { preserveScroll: true });
        }
    };
    const remove = (order: Order) => {
        if (confirm(t('Remove the order from :name?', { name: order.member }))) router.delete(`${url}/orders/${order.id}`, { preserveScroll: true });
    };
    const removeCampaign = () => {
        if (confirm(t('Delete this campaign?'))) router.delete(url);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={campaign.name} />
            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <div className="flex flex-wrap items-center gap-3">
                            <h1 className="text-3xl font-bold">{campaign.name}</h1>
                            <CampaignStatus campaign={campaign} />
                        </div>
                        {campaign.description && <p className="mt-2 whitespace-pre-line text-muted-foreground">{campaign.description}</p>}
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {campaign.is_closed ? (
                            <>
                                {([['labels', t('Print labels')], ['cards', t('Print cards')]] as const).map(([file, label]) => (
                                    <Button key={file} asChild>
                                        <a href={`${url}/${file}`} target="_blank" rel="noreferrer"><Printer className="me-2 h-4 w-4" />{label}</a>
                                    </Button>
                                ))}
                                <Button variant="outline" onClick={reopen}>{t('Reopen')}</Button>
                            </>
                        ) : (
                            <Button disabled={orders.length === 0} onClick={close}>{t('Close and invoice')}</Button>
                        )}
                        <Button asChild variant="outline"><Link href={`${url}/edit`}><Edit className="me-2 h-4 w-4" />{t('Edit')}</Link></Button>
                        {orders.length === 0 && <Button variant="outline" onClick={removeCampaign}><Trash2 className="me-2 h-4 w-4" />{t('Delete')}</Button>}
                    </div>
                </div>

                <FlashMessages />

                <div className="flex flex-wrap gap-x-6 gap-y-1 text-sm text-muted-foreground">
                    <span>{t('Order by :date', { date: formatDay(campaign.closes_on, locale) })}</span>
                    <span>{t(':price each', { price: money(campaign.price) })}</span>
                    {campaign.all_price !== null && <span>{t('Everyone: :price', { price: money(campaign.all_price) })}</span>}
                    {campaign.gl_account && <span>{t('GL account')}: {campaign.gl_account}</span>}
                </div>
                <p className="text-sm text-muted-foreground">
                    {campaign.is_closed
                        ? t('Labels fit Avery 5163 (2 x 4 in). Cards print four to a Letter sheet. Print at 100%, not "fit to page". Late orders are invoiced right away.')
                        : t('Closing adds the baskets sent in return, invoices each sender once, and lets you print labels and cards.')}
                </p>

                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 className="text-lg font-semibold">{t('Orders: :count', { count: orders.length })} · {money(total)}</h2>
                    <Button variant="outline" onClick={() => setEditing('new')}><Plus className="me-2 h-4 w-4" />{campaign.is_closed ? t('Add late order') : t('Add order')}</Button>
                </div>

                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-sm">
                        <thead className="border-b bg-muted/50 text-muted-foreground">
                            <tr>
                                {['Sender', 'Name on the cards', 'Chosen', 'Sent in return', 'Total', 'Invoice'].map((heading) => (
                                    <th key={heading} className="whitespace-nowrap px-4 py-2 text-start font-medium">{t(heading)}</th>
                                ))}
                                <th className="px-4 py-2"><span className="sr-only">{t('Actions')}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            {orders.length === 0 && <tr><td colSpan={7} className="px-4 py-6 text-center text-muted-foreground">{t('No orders yet.')}</td></tr>}
                            {orders.map((order) => (
                                <tr key={order.id} className="border-b last:border-0">
                                    <td className="px-4 py-2 font-medium"><bdi>{order.member}</bdi></td>
                                    <td className="px-4 py-2"><bdi>{order.card_name}</bdi></td>
                                    <td className="px-4 py-2 tabular-nums">{order.chosen}{order.send_to_all && ` (${t('Everyone')})`}</td>
                                    <td className="px-4 py-2 tabular-nums">{order.reciprocate ? order.returned : '—'}</td>
                                    <td className="px-4 py-2 tabular-nums">{money(order.total)}</td>
                                    <td className="whitespace-nowrap px-4 py-2">
                                        {order.invoice ? (
                                            <span className="inline-flex items-center gap-2">
                                                {canSeeInvoices
                                                    ? <Link href={`/admin/invoices/${order.invoice.id}`} className="text-primary hover:underline">{order.invoice.invoice_number}</Link>
                                                    : order.invoice.invoice_number}
                                                <Badge variant="outline">{t(order.invoice.status)}</Badge>
                                            </span>
                                        ) : '—'}
                                    </td>
                                    <td className="whitespace-nowrap px-4 py-2 text-end">
                                        {!campaign.is_closed && (
                                            <>
                                                <Button variant="ghost" size="sm" onClick={() => setEditing(order)}>{t('Edit')}</Button>
                                                <Button variant="ghost" size="sm" onClick={() => remove(order)}>{t('Remove')}</Button>
                                            </>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>

            <Dialog open={editing !== null} onOpenChange={(open) => !open && setEditing(null)}>
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                    {editing && <OrderDialog campaign={campaign} orders={orders} people={people} senders={senders} order={editing === 'new' ? null : editing} onDone={() => setEditing(null)} />}
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}

function OrderDialog({ campaign, orders, people, senders, order, onDone }: Readonly<{ campaign: Campaign; orders: Order[]; people: Person[]; senders: Person[]; order: Order | null; onDone: () => void }>) {
    const { t } = useTranslation();
    const { data, setData, post, processing, errors } = useForm<OrderDraft & { member_id: number | null }>({
        member_id: order?.member_id ?? null,
        card_name: order?.card_name ?? '',
        send_to_all: order?.send_to_all ?? false,
        reciprocate: order?.reciprocate ?? false,
        recipient_ids: order?.recipient_ids ?? [],
    });
    const ordered = new Set(orders.map((other) => other.member_id));
    const recipients = people.filter((person) => person.id !== data.member_id);

    const chooseSender = (id: number) => setData({
        ...data,
        member_id: id,
        card_name: senders.find((person) => person.id === id)?.name.slice(0, 60) ?? '',
        recipient_ids: data.recipient_ids.filter((other) => other !== id),
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        post(`/admin/purim-baskets/${campaign.id}/orders`, {
            preserveScroll: true,
            onSuccess: (page) => {
                // A refused order comes back with a message; keep the choices for another try.
                const { error } = (page.props.flash ?? {}) as { error?: string | null };
                if (error) alert(error);
                else onDone();
            },
        });
    };

    return (
        <form onSubmit={submit} className="space-y-6">
            <DialogHeader>
                <DialogTitle>{order ? order.member : campaign.is_closed ? t('Add late order') : t('Add order')}</DialogTitle>
                <DialogDescription>
                    {campaign.is_closed
                        ? t('This order is invoiced as soon as you save it, and then it can\'t be changed.')
                        : t('Order for a member who called the office.')}
                </DialogDescription>
            </DialogHeader>
            {!order && (
                <div className="space-y-1">
                    <Label htmlFor="member_id">{t('Sender')}</Label>
                    <select id="member_id" required value={data.member_id ?? ''} onChange={(e) => chooseSender(Number(e.target.value))}
                        className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm">
                        <option value="" disabled>{t('Choose a member')}</option>
                        {senders.filter((person) => !ordered.has(person.id)).map((person) => <option key={person.id} value={person.id}>{person.name}</option>)}
                    </select>
                    {errors.member_id && <p className="text-sm text-red-600">{errors.member_id}</p>}
                </div>
            )}
            <OrderFields campaign={campaign} people={recipients} everyone={recipients.length} value={data} onChange={(changes) => setData({ ...data, ...changes })} errors={errors} />
            <DialogFooter>
                <Button type="button" variant="outline" onClick={onDone}>{t('Cancel')}</Button>
                <Button type="submit" disabled={processing || !data.member_id}>{t('Save')}</Button>
            </DialogFooter>
        </form>
    );
}
