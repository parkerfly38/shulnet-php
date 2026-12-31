import { parseLocal } from '@/components/calendar/format';
import HistoryFiltersForm, { type HistoryFilters } from '@/components/gabbai/history-filters';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { Download } from 'lucide-react';

interface ReceivedRow {
    member_id: number;
    name: string;
    count: number;
    last: string;
    honors: { date: string; honor: string; portion: string | null }[];
}

interface WaitingRow {
    member_id: number;
    name: string;
    last: string | null;
    next: string | null;
}

interface Props {
    filters: HistoryFilters;
    member: { id: number; first_name: string; last_name: string } | null;
    types: { key: string; name: string }[];
    rows: ReceivedRow[] | WaitingRow[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Gabbai Management', href: '/admin/gabbai' },
    { title: 'Honor history', href: '/admin/gabbai/history' },
];
const PATH = '/admin/gabbai/history';
const cell = 'px-3 py-2 text-start align-top';

/** Only what the view uses, so the address stays short. */
function query({ view, from, to, months, honor, member_id }: HistoryFilters): Record<string, string> {
    return {
        view,
        ...(view === 'received' ? { from, to } : { months: String(months) }),
        ...(honor ? { honor } : {}),
        ...(member_id ? { member_id: String(member_id) } : {}),
    };
}

export default function HonorHistory({ filters, member, types, rows }: Readonly<Props>) {
    const { t, locale } = useTranslation();
    const url = (next: HistoryFilters, path = PATH) => `${path}?${new URLSearchParams(query(next))}`;
    const day = (value: string) => new Intl.DateTimeFormat(locale, { dateStyle: 'medium' }).format(parseLocal(value));

    const waiting = filters.view === 'waiting';
    const views = [
        { view: 'received' as const, label: t('Honors received') },
        { view: 'waiting' as const, label: t('Not honored lately') },
    ];
    const headings = waiting ? [t('Member'), t('Last honor'), t('Next honor')] : [t('Member'), t('Honors received'), t('Last honor')];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Honor history')} />
            <div className="max-w-5xl space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold">{t('Honor history')}</h1>
                        <p className="text-muted-foreground">{t('See who has had honors and who has gone without, so they can be shared fairly.')}</p>
                    </div>
                    <Button variant="outline" asChild>
                        <a href={url(filters, `${PATH}/export`)}>
                            <Download className="h-4 w-4" aria-hidden />
                            {t('Export to Excel')}
                        </a>
                    </Button>
                </div>

                <nav className="flex gap-2 border-b">
                    {views.map(({ view, label }) => (
                        <Link
                            key={view}
                            href={url({ ...filters, view })}
                            aria-current={view === filters.view ? 'page' : undefined}
                            className={`-mb-px border-b-2 px-3 py-2 text-sm font-medium ${view === filters.view ? 'border-primary' : 'border-transparent text-muted-foreground hover:text-foreground'}`}
                        >
                            {label}
                        </Link>
                    ))}
                </nav>

                <HistoryFiltersForm
                    key={JSON.stringify(filters)}
                    filters={filters}
                    member={member}
                    types={types}
                    onApply={(next) => router.get(PATH, query(next), { preserveState: true, preserveScroll: true })}
                />

                {rows.length === 0 ? (
                    <p className="text-muted-foreground">{waiting ? t('No current member matches.') : t('No honors in these dates.')}</p>
                ) : (
                    <div className="space-y-2">
                        <p className="text-sm text-muted-foreground">{t('Members: :count', { count: rows.length })}</p>
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="border-b bg-muted/50">
                                    <tr>
                                        {headings.map((heading) => (
                                            <th key={heading} scope="col" className={`${cell} font-medium`}>
                                                {heading}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {rows.map((row) => (
                                        <tr key={row.member_id}>
                                            <td className={`${cell} font-medium`}>
                                                <bdi>{row.name}</bdi>
                                            </td>
                                            {'honors' in row ? (
                                                <>
                                                    <td className={cell}>
                                                        <details open={rows.length === 1}>
                                                            <summary className="cursor-pointer">{row.count}</summary>
                                                            <ul className="mt-1 space-y-1 text-muted-foreground">
                                                                {row.honors.map((honor, i) => (
                                                                    <li key={i}>
                                                                        {day(honor.date)} · <bdi>{honor.honor}</bdi>
                                                                        {honor.portion && (
                                                                            <>
                                                                                {' · '}
                                                                                <bdi>{honor.portion}</bdi>
                                                                            </>
                                                                        )}
                                                                    </li>
                                                                ))}
                                                            </ul>
                                                        </details>
                                                    </td>
                                                    <td className={cell}>{day(row.last)}</td>
                                                </>
                                            ) : (
                                                <>
                                                    <td className={cell}>{row.last ? day(row.last) : t('Never')}</td>
                                                    <td className={cell}>{row.next && day(row.next)}</td>
                                                </>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
