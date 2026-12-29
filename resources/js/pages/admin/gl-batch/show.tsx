import { AccountTotals, type AccountTotal, type Batch, BatchStatus, cell, METHOD_LABELS, Problems, useMoney } from '@/components/gl-batch/shared';
import { parseLocal } from '@/components/calendar/format';
import FlashMessages from '@/components/seating/flash-messages';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';

interface Entry {
    id: number;
    date: string;
    correction: boolean;
    amount: number;
    reference: string | null;
    name: string | null;
    method: string;
}

interface Props {
    batch: Batch;
    accounts: AccountTotal[];
    entries: Entry[];
}

export default function GLBatchShow({ batch, accounts, entries }: Readonly<Props>) {
    const { t, locale } = useTranslation();
    const { errors } = usePage().props;
    const money = useMoney();
    const path = `/admin/gl-batch/${batch.id}`;
    const day = (value: string) => new Intl.DateTimeFormat(locale, { dateStyle: 'medium' }).format(parseLocal(value));
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'GL Batches', href: '/admin/gl-batch' },
        { title: batch.number, href: path },
    ];
    const posted = batch.status === 'posted';

    const voidBatch = () => {
        if (confirm(t('Void batch :number? Only do this if it is not in your accounting software. Its payments can then go in a new batch.', { number: batch.number }))) {
            router.delete(path);
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${t('Batch')} ${batch.number}`} />
            <div className="max-w-5xl space-y-6 p-4">
                <div>
                    <h1 className="flex flex-wrap items-center gap-3 text-2xl font-bold">
                        {t('Batch')} {batch.number} <BatchStatus status={batch.status} />
                    </h1>
                    <p className="text-muted-foreground">
                        {day(batch.start_date)} – {day(batch.end_date)} · {t('Made by')} <bdi>{batch.made_by}</bdi>
                    </p>
                </div>
                <FlashMessages />
                {errors.batch && <Problems messages={[errors.batch]} />}

                {batch.status === 'voided' ? (
                    <p className="text-muted-foreground">{t('This batch was voided.')}</p>
                ) : (
                    <>
                        <div className="flex flex-wrap gap-2">
                            <Button asChild>
                                <a href={`${path}/quickbooks`} download>
                                    <Download className="h-4 w-4" aria-hidden />
                                    {t('QuickBooks file (CSV)')}
                                </a>
                            </Button>
                            <Button variant="outline" asChild>
                                <a href={`${path}/details`} download>
                                    <Download className="h-4 w-4" aria-hidden />
                                    {t('Details (Excel)')}
                                </a>
                            </Button>
                            <Button variant="outline" onClick={() => router.put(`${path}/posted`, { posted: !posted }, { preserveScroll: true })}>
                                {posted ? t('Mark as not entered') : t('Mark as entered')}
                            </Button>
                            {!posted && (
                                <Button variant="destructive" onClick={voidBatch}>
                                    {t('Void batch')}
                                </Button>
                            )}
                        </div>

                        {!posted && (
                            <ol className="list-decimal space-y-1 ps-5 text-sm text-muted-foreground">
                                <li>{t('In QuickBooks Online, turn off account numbers while you import (Account and settings, Advanced).')}</li>
                                <li>{t('Go to Settings, Import data, Journal entries, and choose the CSV file. Dates are month/day/year.')}</li>
                                <li>{t('Check the totals against this page, then choose "Mark as entered" here.')}</li>
                            </ol>
                        )}

                        <AccountTotals accounts={accounts} />

                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="border-b bg-muted/50">
                                    <tr>
                                        {[t('Date'), t('Invoice'), t('Name'), t('Method'), t('Amount')].map((heading) => (
                                            <th key={heading} scope="col" className={`${cell} font-medium`}>
                                                {heading}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {entries.map((entry) => (
                                        <tr key={entry.id}>
                                            <td className={cell}>{day(entry.date)}</td>
                                            <td className={cell}>{entry.reference ?? t('Gift')}</td>
                                            <td className={cell}>
                                                <bdi>{entry.name}</bdi>
                                            </td>
                                            <td className={cell}>
                                                {t(METHOD_LABELS[entry.method] ?? entry.method)}
                                                {entry.correction && ` · ${t('Correction: returned or deleted')}`}
                                            </td>
                                            <td className={`${cell} tabular-nums`}>{money(entry.amount)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </>
                )}
            </div>
        </AppLayout>
    );
}
