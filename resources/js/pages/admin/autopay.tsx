import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { useMoney } from '@/components/fundraising/shared';
import { formatDay, SavedMethod, SavedMethodLabel } from '@/components/payments/saved-method';
import FlashMessages from '@/components/seating/flash-messages';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import { type BreadcrumbItem } from '@/types';

interface Enrollment {
    id: number;
    member: { id: number; name: string };
    since: string;
    method: SavedMethod | null;
    next: { id: number; invoice_number: string; date: string; amount: number } | null;
}

interface Problem {
    id: number;
    invoice_id: number;
    invoice_number: string;
    member: string;
    balance: number;
    status: 'failed' | 'retrying';
    attempts: number;
    next_attempt_on: string | null;
    reason: string | null;
}

interface Props {
    available: boolean;
    retryDays: number[];
    enrollments: Enrollment[];
    problems: Problem[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Autopay', href: '/admin/autopay' },
];
const link = 'text-blue-600 hover:underline dark:text-blue-400';
const th = 'px-3 py-2 text-start font-medium text-muted-foreground';
const td = 'px-3 py-2 align-top';

export default function AdminAutopay({ available, retryDays, enrollments, problems }: Props) {
    const { t } = useTranslation();
    const money = useMoney();

    const turnOff = (enrollment: Enrollment) => {
        if (confirm(t('Turn autopay off for :name? They will need to pay their invoices themselves.', { name: enrollment.member.name }))) {
            router.delete(`/admin/autopay/${enrollment.id}`, { preserveScroll: true });
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Autopay')} />
            <div className="space-y-6 p-4">
                <div>
                    <h1 className="text-2xl font-bold">{t('Autopay')}</h1>
                    <p className="text-muted-foreground">
                        {t('Members turn autopay on under Payment Methods in the member portal. Their open invoices are charged once a day as they come due. Draft invoices are not charged.')}{' '}
                        {retryDays.length > 0
                            ? t('A failed charge is tried again after these waits, in days: :days.', { days: retryDays.join(', ') })
                            : t('A failed charge is not tried again.')}
                    </p>
                </div>
                <FlashMessages />
                {!available && (
                    <p className="rounded border border-yellow-300 bg-yellow-50 px-4 py-3 text-yellow-900 dark:border-yellow-900 dark:bg-yellow-900/20 dark:text-yellow-300">
                        {t('Autopay is not charging anyone. It needs Stripe or Authorize.Net chosen and set up as the payment processor in Settings.')}
                    </p>
                )}

                {problems.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Unpaid invoices autopay could not collect')}</CardTitle>
                            <CardDescription>{t('Failed invoices will not be charged again. Members can still pay them online.')}</CardDescription>
                        </CardHeader>
                        <CardContent className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead className="border-b">
                                    <tr>
                                        <th className={th}>{t('Invoice')}</th>
                                        <th className={th}>{t('Member')}</th>
                                        <th className={th}>{t('Balance')}</th>
                                        <th className={th}>{t('Status')}</th>
                                        <th className={th}>{t('Reason')}</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {problems.map((p) => (
                                        <tr key={p.id}>
                                            <td className={td}>
                                                <Link href={`/admin/invoices/${p.invoice_id}`} className={link}>
                                                    {p.invoice_number}
                                                </Link>
                                            </td>
                                            <td className={td}>{p.member}</td>
                                            <td className={td}>{money(p.balance)}</td>
                                            <td className={td}>
                                                {p.status === 'failed' ? (
                                                    <Badge variant="destructive">{t('Failed')}</Badge>
                                                ) : (
                                                    <Badge variant="secondary">{t('Trying again on :date', { date: formatDay(p.next_attempt_on) })}</Badge>
                                                )}
                                            </td>
                                            <td className={td}>{p.reason}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Members on autopay (:count)', { count: enrollments.length })}</CardTitle>
                    </CardHeader>
                    <CardContent className="overflow-x-auto">
                        {enrollments.length === 0 ? (
                            <p className="text-sm text-muted-foreground">{t('No members are on autopay yet.')}</p>
                        ) : (
                            <table className="w-full text-sm">
                                <thead className="border-b">
                                    <tr>
                                        <th className={th}>{t('Member')}</th>
                                        <th className={th}>{t('Payment Method')}</th>
                                        <th className={th}>{t('Since')}</th>
                                        <th className={th}>{t('Next charge')}</th>
                                        <th className={th}>
                                            <span className="sr-only">{t('Actions')}</span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {enrollments.map((e) => (
                                        <tr key={e.id}>
                                            <td className={td}>
                                                <Link href={`/admin/members/${e.member.id}`} className={link}>
                                                    {e.member.name}
                                                </Link>
                                            </td>
                                            <td className={td}>
                                                {e.method ? <SavedMethodLabel method={e.method} /> : <span className="text-red-600 dark:text-red-400">{t('None to charge')}</span>}
                                            </td>
                                            <td className={td}>{formatDay(e.since)}</td>
                                            <td className={td}>
                                                {e.next ? (
                                                    <Link href={`/admin/invoices/${e.next.id}`} className={link}>
                                                        {money(e.next.amount)}, {formatDay(e.next.date)}
                                                    </Link>
                                                ) : (
                                                    '—'
                                                )}
                                            </td>
                                            <td className={`${td} text-end`}>
                                                <Button variant="outline" size="sm" onClick={() => turnOff(e)}>
                                                    {t('Turn off')}
                                                </Button>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
