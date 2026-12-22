import { type ReactNode, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Mail, Printer } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { useMoney } from '@/components/fundraising/shared';
import { useTranslation } from '@/hooks/use-translation';

export interface StatementRow {
    key: string;
    name: string;
    email: string | null;
    send?: { status: string; error: string | null; sent_at: string | null } | null;
}

interface Column<Row> {
    title: string;
    amount: (row: Row) => number;
}

/** The two kinds of statement, as tabs. */
export function StatementTabs({ current }: Readonly<{ current: 'accounts' | 'taxes' }>) {
    const { t } = useTranslation();
    const tab = (key: string, href: string, title: string) => (
        <Link
            href={href}
            aria-current={current === key ? 'page' : undefined}
            className={`border-b-2 px-3 py-2 text-sm font-medium ${current === key ? 'border-blue-600 text-foreground' : 'border-transparent text-muted-foreground hover:text-foreground'}`}
        >
            {title}
        </Link>
    );

    return (
        <nav className="flex gap-2 border-b" aria-label={t('Statements')}>
            {tab('accounts', '/admin/statements', t('Account Statements'))}
            {tab('taxes', '/admin/statements/taxes', t('Tax Statements'))}
        </nav>
    );
}

function SendStatus({ send }: Readonly<{ send: StatementRow['send'] }>) {
    const { t, locale } = useTranslation();

    if (!send) return <span className="text-muted-foreground">—</span>;

    if (send.status === 'sent') {
        return <span>{t('Sent :date', { date: send.sent_at ? new Date(send.sent_at).toLocaleDateString(locale) : '' })}</span>;
    }

    if (send.status === 'failed') {
        return (
            <div>
                <Badge variant="destructive">{t('Failed')}</Badge>
                <div className="mt-1 max-w-64 text-xs text-muted-foreground">{send.error}</div>
            </div>
        );
    }

    return <Badge variant="outline">{t('Waiting to send')}</Badge>;
}

/** Everyone with a statement, with Print and Email for all of them or the ones ticked. */
export function StatementList<Row extends StatementRow>({
    rows,
    columns,
    url,
    params,
    empty,
    emailWarning,
}: Readonly<{
    rows: Row[];
    columns: Column<Row>[];
    /** Where print and email live, e.g. /admin/statements */
    url: string;
    /** The filters on screen, sent along so "everyone" means everyone listed. */
    params: Record<string, string>;
    empty: ReactNode;
    /** Shown before emailing, e.g. that the year isn't over. */
    emailWarning?: string;
}>) {
    const { t } = useTranslation();
    const money = useMoney();
    const [ticked, setTicked] = useState<string[]>([]);
    const [sending, setSending] = useState(false);

    // Changing a filter can remove someone who was ticked.
    const selected = rows.filter((r) => ticked.includes(r.key));
    const chosen = selected.length ? selected : rows;
    const withEmail = chosen.filter((r) => r.email).length;
    const alreadySent = chosen.filter((r) => r.email && r.send?.status === 'sent').length;
    const data = { ...params, ...(selected.length ? { keys: selected.map((r) => r.key).join(',') } : {}) };

    const email = () => {
        const message = [
            t(withEmail === 1 ? 'Email :count statement now?' : 'Email :count statements now?', { count: withEmail }),
            alreadySent ? t(':count of these people were already sent this statement.', { count: alreadySent }) : '',
            emailWarning ?? '',
        ];

        if (window.confirm(message.filter(Boolean).join('\n\n'))) {
            setSending(true);
            router.post(`${url}/email`, data, { preserveScroll: true, onSuccess: () => setTicked([]), onFinish: () => setSending(false) });
        }
    };

    return (
        <Card>
            <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-2">
                <div>
                    <CardTitle>{t(rows.length === 1 ? ':count statement' : ':count statements', { count: rows.length })}</CardTitle>
                    <CardDescription>{selected.length ? t(':count selected.', { count: selected.length }) : t('None selected means everyone.')}</CardDescription>
                </div>
                <div className="flex gap-2">
                    <Button variant="outline" disabled={rows.length === 0} onClick={() => window.open(`${url}/print?${new URLSearchParams(data)}`, '_blank')}>
                        <Printer className="me-2 h-4 w-4" />
                        {t('Print')}
                    </Button>
                    <Button disabled={withEmail === 0 || sending} onClick={email}>
                        <Mail className="me-2 h-4 w-4" />
                        {sending ? t('Sending...') : t('Email :count', { count: withEmail })}
                    </Button>
                </div>
            </CardHeader>
            <CardContent className="overflow-x-auto">
                <table className="w-full text-sm">
                    <thead>
                        <tr className="border-b text-muted-foreground">
                            <th className="w-8 px-2 py-2">
                                <Checkbox
                                    checked={rows.length > 0 && selected.length === rows.length}
                                    onCheckedChange={(c) => setTicked(c === true ? rows.map((r) => r.key) : [])}
                                    aria-label={t('Select all')}
                                />
                            </th>
                            <th className="px-2 py-2 text-start font-medium">{t('Name')}</th>
                            {columns.map((c) => (
                                <th key={c.title} className="px-2 py-2 text-end font-medium">
                                    {c.title}
                                </th>
                            ))}
                            <th className="px-2 py-2 text-start font-medium">{t('Emailed')}</th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.length === 0 && (
                            <tr>
                                <td colSpan={columns.length + 3} className="py-8 text-center text-muted-foreground">
                                    {empty}
                                </td>
                            </tr>
                        )}
                        {rows.map((r) => (
                            <tr key={r.key} className="border-b last:border-0">
                                <td className="px-2 py-2">
                                    <Checkbox
                                        checked={ticked.includes(r.key)}
                                        onCheckedChange={(c) => setTicked(c === true ? [...ticked, r.key] : ticked.filter((k) => k !== r.key))}
                                        aria-label={t('Select :name', { name: r.name })}
                                    />
                                </td>
                                <td className="px-2 py-2">
                                    <div className="font-medium">{r.name}</div>
                                    <div className="text-xs text-muted-foreground">{r.email ?? t('No email: print instead')}</div>
                                </td>
                                {columns.map((c) => (
                                    <td key={c.title} className="px-2 py-2 text-end tabular-nums">
                                        {money(c.amount(r))}
                                    </td>
                                ))}
                                <td className="px-2 py-2">
                                    <SendStatus send={r.send} />
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </CardContent>
        </Card>
    );
}
