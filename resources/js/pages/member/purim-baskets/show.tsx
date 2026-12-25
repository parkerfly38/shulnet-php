import OrderFields from '@/components/purim-baskets/order-fields';
import { type Campaign, formatDay, type OrderDraft, type Person } from '@/components/purim-baskets/types';
import FlashMessages from '@/components/seating/flash-messages';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency } from '@/lib/utils';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface Order {
    card_name: string;
    send_to_all: boolean;
    reciprocate: boolean;
    recipients: Person[];
    returned: Person[];
    count: number;
    /** Known once ordering is closed. */
    total: number | null;
    invoice: { id: number; invoice_number: string; status: string } | null;
}

interface Props {
    campaign: Campaign & { description: string | null };
    canOrder: boolean;
    everyone: number;
    people: Person[];
    cardName: string;
    order: Order | null;
}

export default function MemberPurimBasketsShow({ campaign, canOrder, everyone, people, cardName, order }: Readonly<Props>) {
    const { t, locale } = useTranslation();
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'My Dashboard', href: '/member/dashboard' },
        { title: 'Purim Baskets', href: '/member/purim-baskets' },
        { title: campaign.name, href: `/member/purim-baskets/${campaign.id}` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={campaign.name} />
            <div className="flex h-full max-w-3xl flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">{campaign.name}</h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {campaign.takes_orders ? t('Order by :date', { date: formatDay(campaign.closes_on, locale) }) : t('Ordering has ended')}
                    </p>
                    {campaign.description && <p className="mt-2 whitespace-pre-line text-muted-foreground">{campaign.description}</p>}
                </div>
                <FlashMessages />

                {canOrder ? (
                    <OrderForm key={order ? 'saved' : 'new'} campaign={campaign} everyone={everyone} people={people} cardName={cardName} order={order} />
                ) : (
                    order ? <OrderSummary campaign={campaign} order={order} /> : <p className="text-muted-foreground">{t('Only current adult members can send baskets.')}</p>
                )}
            </div>
        </AppLayout>
    );
}

function OrderForm({ campaign, everyone, people, cardName, order }: Readonly<Omit<Props, 'canOrder'>>) {
    const { t } = useTranslation();
    const { data, setData, post, processing, errors } = useForm<OrderDraft>({
        card_name: order?.card_name ?? cardName,
        send_to_all: order?.send_to_all ?? false,
        reciprocate: order?.reciprocate ?? false,
        recipient_ids: order?.recipients.map((person) => person.id) ?? [],
    });

    // Someone the office added may not be on the members' list; keep them where they can be seen and unticked.
    const listed = new Set(people.map((person) => person.id));
    const choices = [...(order?.recipients.filter((person) => !listed.has(person.id)) ?? []), ...people];

    const submit = (e: FormEvent) => {
        e.preventDefault();
        // Back to the top, where the message is, unless a field needs fixing.
        post(`/member/purim-baskets/${campaign.id}`, { preserveScroll: 'errors' });
    };

    const cancel = () => {
        if (confirm(t('Cancel your whole basket order?'))) router.delete(`/member/purim-baskets/${campaign.id}`);
    };

    return (
        <form onSubmit={submit}>
            <Card>
                <CardHeader><CardTitle className="text-lg">{order ? t('Your order') : t('New order')}</CardTitle></CardHeader>
                <CardContent className="space-y-6">
                    <OrderFields campaign={campaign} people={choices} everyone={everyone} value={data} onChange={(changes) => setData({ ...data, ...changes })} errors={errors} />
                    <p className="text-sm text-muted-foreground">{t('You can change your order until ordering ends. Your invoice comes after that.')}</p>
                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" disabled={processing}>{order ? t('Save changes') : t('Place order')}</Button>
                        {order && <Button type="button" variant="outline" disabled={processing} onClick={cancel}>{t('Cancel order')}</Button>}
                    </div>
                </CardContent>
            </Card>
        </form>
    );
}

function OrderSummary({ campaign, order }: Readonly<{ campaign: Campaign; order: Order }>) {
    const { t } = useTranslation();
    const { currency, onlinePayments } = usePage<SharedData>().props;
    const { invoice } = order;

    return (
        <Card>
            <CardHeader><CardTitle className="text-lg">{t('Your order')}</CardTitle></CardHeader>
            <CardContent className="space-y-4 text-sm">
                <p>{t('Name on the cards')}: <bdi className="font-medium">{order.card_name}</bdi></p>
                {order.send_to_all && <p>{campaign.is_closed ? t('Everyone (:count people)', { count: order.count }) : t('Everyone')}</p>}
                <Names title={t('Baskets you chose')} people={order.recipients} />
                <Names title={t('Sent in return')} people={order.returned} />
                {order.total === null ? (
                    <p className="text-muted-foreground">{t('The office is finishing the orders. Your invoice comes after that.')}</p>
                ) : (
                    <p className="flex justify-between text-base font-semibold">
                        <span>{t('Total')}</span><span className="tabular-nums">{formatCurrency(order.total, currency)}</span>
                    </p>
                )}
                {invoice && (
                    <p className="flex flex-wrap items-center gap-3">
                        <Link href={`/member/invoices/${invoice.id}`} className="text-primary hover:underline">{invoice.invoice_number}</Link>
                        <Badge variant="outline">{t(invoice.status)}</Badge>
                        {onlinePayments && !['paid', 'cancelled'].includes(invoice.status) && (
                            <Link href={`/member/invoices/${invoice.id}/pay`} className="font-medium text-primary hover:underline">{t('Pay now')}</Link>
                        )}
                    </p>
                )}
            </CardContent>
        </Card>
    );
}

function Names({ title, people }: Readonly<{ title: string; people: Person[] }>) {
    if (people.length === 0) return null;

    return (
        <div>
            <h2 className="font-medium">{title} ({people.length})</h2>
            <ul className="mt-1 grid text-muted-foreground sm:grid-cols-2">
                {people.map((person) => <li key={person.id}><bdi>{person.name}</bdi></li>)}
            </ul>
        </div>
    );
}
