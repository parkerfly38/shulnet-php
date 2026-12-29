import FlashMessages from '@/components/seating/flash-messages';
import { type Batch, cell, link, PATH, QuietNotice, type Status, StatusBadge, STATUSES, useAudienceLabel, useProgress } from '@/components/text-messages/shared';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, usePoll } from '@inertiajs/react';

interface Message {
    id: number;
    sms_batch_id: number | null;
    member_id: number;
    member: string;
    phone: string;
    kind: 'office' | 'yahrzeit' | 'honor' | 'invoice';
    body: string;
    status: Status;
    error: string | null;
    at: string;
}

interface Props {
    /** The office's text these belong to, or null for the whole log. */
    batch: Batch | null;
    quietUntil: string | null;
    timezone: string;
    filters: { status: Status | null; member: { id: number; first_name: string; last_name: string } | null };
    messages: { data: Message[]; prev_page_url: string | null; next_page_url: string | null };
}

const KINDS = { office: 'Office', yahrzeit: 'Yahrzeit reminder', honor: 'Honor reminder', invoice: 'Invoice reminder' };
const REFRESH_MS = 15000;

export default function TextMessageLog({ batch, quietUntil, timezone, filters, messages }: Readonly<Props>) {
    const { t, locale } = useTranslation();
    const audienceLabel = useAudienceLabel();
    const progress = useProgress();
    usePoll(REFRESH_MS, { only: ['batch', 'messages', 'quietUntil'] });

    const title = batch ? t('Text message') : t('All texts');
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Dashboard', href: '/dashboard' },
        { title: 'Text Messages', href: PATH },
        { title, href: batch ? `${PATH}/${batch.id}` : `${PATH}/log` },
    ];
    const waiting = batch ? batch.waiting > 0 : messages.data.some((m) => m.status === 'queued');

    const filterStatus = (status: string) =>
        router.get(`${PATH}/log`, { ...(status && { status }), ...(filters.member && { member: filters.member.id }) }, { preserveScroll: true });
    const cancel = () => {
        if (batch && window.confirm(t('Cancel the texts that have not gone out yet?'))) {
            router.post(`${PATH}/${batch.id}/cancel`, {}, { preserveScroll: true });
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />
            <div className="max-w-5xl space-y-6 p-4">
                <h1 className="text-2xl font-bold">{title}</h1>
                <FlashMessages />
                {waiting && <QuietNotice until={quietUntil} timezone={timezone} />}

                {batch ? (
                    <div className="space-y-2">
                        <p dir="auto" className="max-w-xl rounded-lg bg-muted px-3 py-2 text-sm break-words whitespace-pre-wrap">
                            {batch.body}
                        </p>
                        <p className="text-sm text-muted-foreground">
                            {audienceLabel(batch)} · <bdi>{batch.created_by_name}</bdi> · {new Date(batch.created_at).toLocaleString(locale)}
                        </p>
                        <p className="text-sm">{progress(batch)}</p>
                        {batch.waiting > 0 && (
                            <Button variant="outline" size="sm" onClick={cancel}>
                                {t('Cancel waiting texts')}
                            </Button>
                        )}
                    </div>
                ) : (
                    <div className="flex flex-wrap items-center gap-3">
                        <select
                            className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                            aria-label={t('Status')}
                            value={filters.status ?? ''}
                            onChange={(e) => filterStatus(e.target.value)}
                        >
                            <option value="">{t('Any status')}</option>
                            {Object.entries(STATUSES).map(([status, { label }]) => (
                                <option key={status} value={status}>
                                    {t(label)}
                                </option>
                            ))}
                        </select>
                        {filters.member && (
                            <p className="text-sm">
                                <bdi>{`${filters.member.first_name} ${filters.member.last_name}`}</bdi> ·{' '}
                                <Link href={`${PATH}/log`} className={link}>
                                    {t('Show everyone')}
                                </Link>
                            </p>
                        )}
                    </div>
                )}

                {messages.data.length === 0 ? (
                    <p className="text-muted-foreground">{t('No texts to show.')}</p>
                ) : (
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="border-b bg-muted/50">
                                <tr>
                                    {[t('Member'), t('Phone'), ...(batch ? [] : [t('Message')]), t('Status'), t('Date')].map((heading) => (
                                        <th key={heading} scope="col" className={`${cell} font-medium`}>
                                            {heading}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {messages.data.map((m) => (
                                    <tr key={m.id}>
                                        <td className={cell}>
                                            <Link href={`/admin/members/${m.member_id}`} className={link}>
                                                <bdi>{m.member}</bdi>
                                            </Link>
                                        </td>
                                        <td className={`${cell} whitespace-nowrap`}>
                                            <bdi dir="ltr">{m.phone}</bdi>
                                        </td>
                                        {!batch && (
                                            <td className={cell}>
                                                <p className="text-xs text-muted-foreground">{t(KINDS[m.kind])}</p>
                                                <p dir="auto" className="max-w-sm break-words whitespace-pre-wrap">
                                                    {m.body}
                                                </p>
                                            </td>
                                        )}
                                        <td className={cell}>
                                            <StatusBadge status={m.status} />
                                            {m.error && <p className="mt-1 max-w-xs text-xs break-words text-muted-foreground">{m.error}</p>}
                                        </td>
                                        <td className={`${cell} whitespace-nowrap`}>{new Date(m.at).toLocaleString(locale, { dateStyle: 'medium', timeStyle: 'short' })}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <div className="flex gap-2">
                    {messages.prev_page_url && (
                        <Button variant="outline" size="sm" asChild>
                            <Link href={messages.prev_page_url}>{t('Previous')}</Link>
                        </Button>
                    )}
                    {messages.next_page_url && (
                        <Button variant="outline" size="sm" asChild>
                            <Link href={messages.next_page_url}>{t('Next')}</Link>
                        </Button>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
