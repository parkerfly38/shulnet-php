import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import AppLayout from '@/layouts/app-layout';
import { useMoney } from '@/components/fundraising/shared';
import { AddMethod } from '@/components/payments/add-method';
import { formatDay, SavedMethod, SavedMethodLabel } from '@/components/payments/saved-method';
import FlashMessages from '@/components/seating/flash-messages';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import { type BreadcrumbItem } from '@/types';

interface AutopayInfo {
    on: boolean;
    since: string | null;
    authorization: string;
    upcoming: { id: number; invoice_number: string; date: string; amount: number; retrying: boolean }[];
}

interface Props {
    enabled: boolean;
    bankEnabled: boolean;
    processor: string;
    stripePublicKey: string | null;
    member: { name: string; email: string | null };
    methods: SavedMethod[];
    autopay: AutopayInfo;
}

function AutopayCard({ autopay, methods, enabled }: { autopay: AutopayInfo; methods: SavedMethod[]; enabled: boolean }) {
    const { t } = useTranslation();
    const money = useMoney();
    const [authorized, setAuthorized] = useState(false);
    const [busy, setBusy] = useState(false);
    const current = methods.find((m) => m.is_default);
    const options = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };

    const turnOff = () => {
        if (confirm(t('Turn autopay off? You will need to pay your invoices yourself.'))) {
            router.delete('/member/autopay', { ...options, onSuccess: () => setAuthorized(false) });
        }
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    {t('Autopay')}
                    <Badge variant={autopay.on ? 'default' : 'secondary'}>{autopay.on ? t('On') : t('Off')}</Badge>
                </CardTitle>
                <CardDescription>
                    {autopay.on
                        ? t('On since :date. Each invoice is charged on its due date and you get a receipt by email.', { date: formatDay(autopay.since) })
                        : t('Have each invoice charged on its due date and get a receipt by email. Invoices that are already past due are not included.')}
                </CardDescription>
            </CardHeader>
            <CardContent className="space-y-4">
                {autopay.on ? (
                    <>
                        {current && enabled ? (
                            <div className="flex flex-wrap items-center gap-2 text-sm">
                                <span>{t('Charges go to')}</span>
                                <SavedMethodLabel method={current} />
                            </div>
                        ) : (
                            <p className="text-sm text-red-600 dark:text-red-400">{t('There is no payment method to charge. Add one above, or turn autopay off.')}</p>
                        )}
                        <div>
                            <h3 className="mb-2 text-sm font-medium">{t('Coming up')}</h3>
                            {autopay.upcoming.length === 0 ? (
                                <p className="text-sm text-muted-foreground">{t('No invoices are scheduled right now. New ones are added when the office issues them.')}</p>
                            ) : (
                                <ul className="divide-y rounded-md border">
                                    {autopay.upcoming.map((invoice) => (
                                        <li key={invoice.id} className="flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-sm">
                                            <Link href={`/member/invoices/${invoice.id}`} className="text-blue-600 hover:underline dark:text-blue-400">
                                                {invoice.invoice_number}
                                            </Link>
                                            <span className="text-muted-foreground">
                                                {invoice.retrying ? t('Trying again on :date', { date: formatDay(invoice.date) }) : formatDay(invoice.date)}
                                            </span>
                                            <span className="font-medium">{money(invoice.amount)}</span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                        <Button variant="outline" onClick={turnOff} disabled={busy}>
                            {t('Turn off autopay')}
                        </Button>
                    </>
                ) : methods.length === 0 ? (
                    <p className="text-sm text-muted-foreground">{t('Save a payment method first, then you can turn autopay on.')}</p>
                ) : (
                    <>
                        <label className="flex items-start gap-2 text-sm">
                            <input type="checkbox" className="mt-1" checked={authorized} onChange={(e) => setAuthorized(e.target.checked)} />
                            <span>{autopay.authorization}</span>
                        </label>
                        <Button onClick={() => router.post('/member/autopay', { authorized }, options)} disabled={!authorized || busy}>
                            {t('Turn on autopay')}
                        </Button>
                    </>
                )}
            </CardContent>
        </Card>
    );
}

export default function PaymentMethods({ enabled, bankEnabled, processor, stripePublicKey, member, methods, autopay }: Props) {
    const { t } = useTranslation();
    const [adding, setAdding] = useState(false);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'My Dashboard', href: '/member/dashboard' },
        { title: 'Payment Methods', href: '/member/payment-methods' },
    ];

    const remove = (method: SavedMethod) => {
        if (confirm(t('Remove :method?', { method: method.name }))) {
            router.delete(`/member/payment-methods/${method.id}`, { preserveScroll: true });
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Payment Methods')} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4">
                <h1 className="text-2xl font-bold">{t('Payment Methods')}</h1>
                <FlashMessages />

                {enabled ? (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Saved cards and bank accounts')}</CardTitle>
                            <CardDescription>{t('Kept by our payment processor. We store only the last four digits.')}</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {methods.length === 0 && !adding && <p className="text-sm text-muted-foreground">{t('You have not saved a payment method yet.')}</p>}
                            {methods.length > 0 && (
                                <ul className="divide-y rounded-md border">
                                    {methods.map((method) => (
                                        <li key={method.id} className="flex flex-wrap items-center justify-between gap-2 px-3 py-2">
                                            <SavedMethodLabel method={method} />
                                            <span className="flex gap-1">
                                                {!method.is_default && (
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        onClick={() => router.put(`/member/payment-methods/${method.id}/default`, {}, { preserveScroll: true })}
                                                    >
                                                        {t('Make default')}
                                                    </Button>
                                                )}
                                                <Button variant="ghost" size="sm" aria-label={t('Remove :method', { method: method.name })} onClick={() => remove(method)}>
                                                    {t('Remove')}
                                                </Button>
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                            {adding ? (
                                <div className="space-y-3 rounded-md border p-4">
                                    <AddMethod
                                        processor={processor}
                                        stripePublicKey={stripePublicKey}
                                        bankEnabled={bankEnabled}
                                        billing={member}
                                        onSaved={() => setAdding(false)}
                                    />
                                    <Button variant="ghost" size="sm" onClick={() => setAdding(false)}>
                                        {t('Cancel')}
                                    </Button>
                                </div>
                            ) : (
                                <Button variant="outline" onClick={() => setAdding(true)}>
                                    <Plus className="me-2 h-4 w-4" />
                                    {t('Add a payment method')}
                                </Button>
                            )}
                        </CardContent>
                    </Card>
                ) : (
                    <p className="text-muted-foreground">{t('Payment methods can\'t be saved right now. Please contact the office with any questions.')}</p>
                )}

                {(enabled || autopay.on) && <AutopayCard autopay={autopay} methods={methods} enabled={enabled} />}
            </div>
        </AppLayout>
    );
}
