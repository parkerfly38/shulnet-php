import AccountsForm, { type Account, type ChosenAccounts } from '@/components/gl-batch/accounts-form';
import { AccountTotals, type AccountTotal, type Batch, BatchStatus, cell, Problems, useMoney } from '@/components/gl-batch/shared';
import { parseLocal } from '@/components/calendar/format';
import FlashMessages from '@/components/seating/flash-messages';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';

interface Props {
    dates: { start_date: string; end_date: string };
    preview: { count: number; accounts: AccountTotal[]; problems: string[]; earlier: number };
    batches: { data: Batch[]; prev_page_url: string | null; next_page_url: string | null };
    accounts: Account[];
    methods: string[];
    chosen: ChosenAccounts;
}

const PATH = '/admin/gl-batch';
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Reports & Exports', href: '/admin/reports' },
    { title: 'GL Batches', href: PATH },
];

export default function GLBatches({ dates, preview, batches, accounts, methods, chosen }: Readonly<Props>) {
    const { t, locale } = useTranslation();
    const { errors } = usePage().props;
    const money = useMoney();
    const [draft, setDraft] = useState(dates);
    const [number, setNumber] = useState('');
    const [busy, setBusy] = useState(false);
    const day = (value: string) => new Intl.DateTimeFormat(locale, { dateStyle: 'medium' }).format(parseLocal(value));
    // The button makes the batch that is on screen, so changed dates must be previewed first.
    const stale = draft.start_date !== dates.start_date || draft.end_date !== dates.end_date;

    const show = (e: FormEvent) => {
        e.preventDefault();
        router.get(PATH, draft, { preserveState: true, preserveScroll: true });
    };
    const make = () =>
        router.post(PATH, { ...dates, number }, { preserveScroll: 'errors', onStart: () => setBusy(true), onFinish: () => setBusy(false) });

    const date = (id: 'start_date' | 'end_date', label: string) => (
        <div className="space-y-1">
            <Label htmlFor={id}>{label}</Label>
            <Input id={id} type="date" required value={draft[id]} onChange={(e) => setDraft({ ...draft, [id]: e.target.value })} />
            {errors[id] && <p className="text-sm text-destructive">{errors[id]}</p>}
        </div>
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('GL Batches')} />
            <div className="max-w-5xl space-y-6 p-4">
                <div>
                    <h1 className="text-2xl font-bold">{t('GL Batches')}</h1>
                    <p className="text-muted-foreground">
                        {t('Hand payments to QuickBooks or other accounting software in batches. Each payment goes in one batch only, so nothing is entered twice.')}
                    </p>
                </div>
                <FlashMessages />

                <Card>
                    <CardHeader>
                        <CardTitle>{t('New batch')}</CardTitle>
                        <CardDescription>
                            {t('Payments, refunds and gifts in these dates that are not in a batch yet. For your first batch, start after the last day you already entered by hand.')}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <form onSubmit={show} className="flex flex-wrap items-end gap-4">
                            {date('start_date', t('Start Date'))}
                            {date('end_date', t('End Date'))}
                            <Button type="submit" variant="outline">
                                {t('Preview')}
                            </Button>
                        </form>
                        {errors.batch && <Problems messages={[errors.batch]} />}

                        {!stale && (
                            <>
                                {preview.earlier > 0 && (
                                    <Problems
                                        messages={[
                                            t('Dated before :date and in no batch: :count. Choose an earlier start date to include them.', {
                                                date: day(dates.start_date),
                                                count: preview.earlier,
                                            }),
                                        ]}
                                    />
                                )}
                                {preview.count === 0 ? (
                                    <p className="text-muted-foreground">{t('There is nothing new to put in a batch for these dates.')}</p>
                                ) : (
                                    <>
                                        <Problems messages={preview.problems} />
                                        <p className="text-sm text-muted-foreground">{t('Entries: :count', { count: preview.count })}</p>
                                        <AccountTotals accounts={preview.accounts} />
                                        <div className="flex flex-wrap items-end gap-4">
                                            <div className="space-y-1">
                                                <Label htmlFor="number">{t('Batch Number (Optional)')}</Label>
                                                <Input id="number" maxLength={16} value={number} onChange={(e) => setNumber(e.target.value)} />
                                            </div>
                                            <Button onClick={make} disabled={busy || preview.problems.length > 0}>
                                                {t('Make batch')}
                                            </Button>
                                        </div>
                                        {errors.number && <p className="text-sm text-destructive">{errors.number}</p>}
                                    </>
                                )}
                            </>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Accounts for batches')}</CardTitle>
                        <CardDescription>
                            {t('Accounts come from your')}{' '}
                            <Link href="/admin/chart-of-accounts" className="text-blue-600 hover:underline dark:text-blue-400">
                                {t('Chart of Accounts')}
                            </Link>
                            {'. '}
                            {t('If QuickBooks calls an account something else, enter that name on the account.')}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <AccountsForm accounts={accounts} methods={methods} chosen={chosen} />
                    </CardContent>
                </Card>

                <section className="space-y-2">
                    <h2 className="text-lg font-semibold">{t('Batches')}</h2>
                    {batches.data.length === 0 ? (
                        <p className="text-muted-foreground">{t('No batches yet.')}</p>
                    ) : (
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="border-b bg-muted/50">
                                    <tr>
                                        {[t('Batch'), t('Dates'), t('Entries'), t('Total'), t('Made by'), t('Status')].map((heading) => (
                                            <th key={heading} scope="col" className={`${cell} font-medium`}>
                                                {heading}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {batches.data.map((batch) => (
                                        <tr key={batch.id}>
                                            <td className={cell}>
                                                <Link href={`${PATH}/${batch.id}`} className="font-medium text-blue-600 hover:underline dark:text-blue-400">
                                                    {batch.number}
                                                </Link>
                                            </td>
                                            <td className={cell}>
                                                {day(batch.start_date)} – {day(batch.end_date)}
                                            </td>
                                            <td className={cell}>{batch.count}</td>
                                            <td className={`${cell} tabular-nums`}>{money(batch.total)}</td>
                                            <td className={cell}>
                                                <bdi>{batch.made_by}</bdi>
                                            </td>
                                            <td className={cell}>
                                                <BatchStatus status={batch.status} />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                    <div className="flex gap-2">
                        {batches.prev_page_url && (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={batches.prev_page_url}>{t('Previous')}</Link>
                            </Button>
                        )}
                        {batches.next_page_url && (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={batches.next_page_url}>{t('Next')}</Link>
                            </Button>
                        )}
                    </div>
                </section>
            </div>
        </AppLayout>
    );
}
