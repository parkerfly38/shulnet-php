import ReportingNote from '@/components/email-delivery/reporting-note';
import { formatStat, STATS, type DeliveryStats } from '@/components/email-delivery/stats';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';

type Status = 'sending' | 'sent' | 'delivered' | 'bounced' | 'failed' | 'skipped';

interface Delivery {
    id: number;
    email: string;
    status: Status;
    error: string | null;
    opened_at: string | null;
    clicked_at: string | null;
    complained_at: string | null;
    member: { id: number; first_name: string; last_name: string };
}

interface Props {
    campaign: { id: number; name: string };
    email: { id: number; subject: string; sent_at: string | null };
    stats: DeliveryStats | null;
    status: Status | null;
    reporting: boolean;
    tracking: boolean;
    deliveries: { data: Delivery[]; prev_page_url: string | null; next_page_url: string | null; current_page: number; last_page: number };
}

const STATUS_LABELS: Record<Status, string> = {
    sending: 'Sending',
    sent: 'Sent',
    delivered: 'Delivered',
    bounced: 'Bounced',
    failed: 'Failed',
    skipped: 'Skipped',
};

export default function CampaignEmailReport({ campaign, email, stats, status, reporting, tracking, deliveries }: Readonly<Props>) {
    const { t, locale } = useTranslation();
    const url = `/admin/campaigns/${campaign.id}/emails/${email.id}/report`;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Email Campaigns', href: '/admin/campaigns' },
        { title: campaign.name, href: `/admin/campaigns/${campaign.id}` },
        { title: 'Report', href: url },
    ];
    const date = (value: string | null) => (value ? new Date(value).toLocaleString(locale, { dateStyle: 'short', timeStyle: 'short' }) : '—');

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${t('Report')}: ${email.subject}`} />
            <div className="space-y-6 p-4 sm:p-6">
                <div>
                    <h1 className="text-2xl font-semibold">{email.subject}</h1>
                    <p className="text-sm text-muted-foreground">{email.sent_at ? date(email.sent_at) : t('Not sent yet')}</p>
                </div>

                {stats ? (
                    <>
                        <dl className="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-5">
                            {STATS.map(({ key, label }) => (
                                <div key={key} className="rounded-lg border p-4">
                                    <dt className="text-sm text-muted-foreground">{t(label)}</dt>
                                    <dd className="text-2xl font-semibold">{formatStat(stats, key, reporting, tracking)}</dd>
                                </div>
                            ))}
                        </dl>
                        <ReportingNote reporting={reporting} tracking={tracking} />
                        {stats.skipped > 0 && <p className="text-sm">{t(':count skipped because their address bounced before.', { count: stats.skipped })}</p>}
                        {stats.failed > 0 && <p className="text-sm">{t(':count failed for another reason.', { count: stats.failed })}</p>}
                        {stats.complained > 0 && (
                            <p className="text-sm">{t(':count marked it as spam, and were unsubscribed from this campaign.', { count: stats.complained })}</p>
                        )}
                    </>
                ) : (
                    <p className="text-muted-foreground">{t('There are no statistics for this email.')}</p>
                )}

                {stats && (
                    <>
                        <Select value={status ?? 'all'} onValueChange={(value) => router.get(url, value === 'all' ? {} : { status: value })}>
                            <SelectTrigger className="w-48" aria-label={t('Status')}>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">{t('All')}</SelectItem>
                                {(Object.keys(STATUS_LABELS) as Status[]).map((key) => (
                                    <SelectItem key={key} value={key}>
                                        {t(STATUS_LABELS[key])}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>

                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted text-muted-foreground">
                                    <tr>
                                        {['Name', 'Email', 'Status', 'Opened', 'Clicked'].map((heading) => (
                                            <th key={heading} className="px-4 py-3 text-start font-medium">
                                                {t(heading)}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {deliveries.data.map((delivery) => (
                                        <tr key={delivery.id}>
                                            <td className="px-4 py-3">
                                                <Link
                                                    href={`/admin/members/${delivery.member.id}`}
                                                    className="text-blue-600 hover:underline dark:text-blue-400"
                                                >
                                                    {delivery.member.first_name} {delivery.member.last_name}
                                                </Link>
                                            </td>
                                            <td className="px-4 py-3">
                                                <bdi>{delivery.email}</bdi>
                                            </td>
                                            <td className="px-4 py-3">
                                                <Badge variant={delivery.status === 'bounced' || delivery.status === 'failed' ? 'destructive' : 'secondary'}>
                                                    {t(STATUS_LABELS[delivery.status])}
                                                </Badge>
                                                {delivery.complained_at && (
                                                    <Badge variant="outline" className="ms-2">
                                                        {t('Marked as spam')}
                                                    </Badge>
                                                )}
                                                {delivery.error && (
                                                    <p className="mt-1 max-w-md break-words text-xs text-muted-foreground" dir="auto">
                                                        {delivery.error}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 whitespace-nowrap">{date(delivery.opened_at)}</td>
                                            <td className="px-4 py-3 whitespace-nowrap">{date(delivery.clicked_at)}</td>
                                        </tr>
                                    ))}
                                    {deliveries.data.length === 0 && (
                                        <tr>
                                            <td colSpan={5} className="px-4 py-6 text-center text-muted-foreground">
                                                {t('Nobody has this status.')}
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>

                        {deliveries.last_page > 1 && (
                            <div className="flex items-center gap-3 text-sm">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={!deliveries.prev_page_url}
                                    onClick={() => deliveries.prev_page_url && router.get(deliveries.prev_page_url)}
                                >
                                    {t('Previous')}
                                </Button>
                                <span>
                                    {deliveries.current_page} / {deliveries.last_page}
                                </span>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={!deliveries.next_page_url}
                                    onClick={() => deliveries.next_page_url && router.get(deliveries.next_page_url)}
                                >
                                    {t('Next')}
                                </Button>
                            </div>
                        )}
                    </>
                )}
            </div>
        </AppLayout>
    );
}
