import { AuditChanges } from '@/components/audit/audit-changes';
import { type AuditEntry, categoryBadgeClass, eventLabel, formatDateTime } from '@/components/audit/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { ChevronDown, ChevronRight, Search } from 'lucide-react';
import { type FormEvent, Fragment, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Audit Log', href: '/admin/audit-log' },
];

interface Option {
    value: string | number;
    label: string;
}

interface Filters {
    search?: string;
    user_id?: number | string;
    category?: string;
    event?: string;
    type?: string;
    record_id?: number | string;
    from?: string;
    to?: string;
}

interface Props {
    logs: {
        data: AuditEntry[];
        links: { url: string | null; label: string; active: boolean }[];
        from: number | null;
        to: number | null;
        total: number;
        last_page: number;
    };
    filters: Filters;
    options: {
        categories: string[];
        events: string[];
        types: Option[];
        users: Option[];
    };
}

const ALL = 'all';
const CATEGORY_LABELS: Record<string, string> = { change: 'Changes', security: 'Security', access: 'Access' };

function MetadataList({ metadata }: { metadata: Record<string, unknown> | null }) {
    const { t } = useTranslation();
    if (!metadata || Object.keys(metadata).length === 0) return null;

    return (
        <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
            {Object.entries(metadata).map(([key, value]) => (
                <Fragment key={key}>
                    <dt className="font-medium text-muted-foreground">{t(key.replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase()))}</dt>
                    <dd className="break-all font-mono text-xs leading-5">{typeof value === 'object' ? JSON.stringify(value) : String(value)}</dd>
                </Fragment>
            ))}
        </dl>
    );
}

export default function AuditLogIndex({ logs, filters, options }: Readonly<Props>) {
    const { t } = useTranslation();
    const [search, setSearch] = useState(filters.search ?? '');
    const [expanded, setExpanded] = useState<number | null>(null);

    const apply = (changes: Partial<Filters>) => {
        const next = { ...filters, ...changes };
        const query = Object.fromEntries(Object.entries(next).filter(([, v]) => v !== undefined && v !== '' && v !== null && v !== ALL));
        router.get('/admin/audit-log', query, { preserveState: true, preserveScroll: true });
    };

    const onSearch = (e: FormEvent) => {
        e.preventDefault();
        apply({ search });
    };

    const hasFilters = Object.values(filters).some((v) => v !== undefined && v !== null && v !== '');

    const filterSelect = (key: keyof Filters, placeholder: string, items: Option[]) => (
        <Select value={filters[key] ? String(filters[key]) : ALL} onValueChange={(v) => apply({ [key]: v })}>
            <SelectTrigger className="w-44" aria-label={t(placeholder)}>
                <SelectValue placeholder={t(placeholder)} />
            </SelectTrigger>
            <SelectContent>
                <SelectItem value={ALL}>{t(placeholder)}</SelectItem>
                {items.map((item) => (
                    <SelectItem key={item.value} value={String(item.value)}>
                        {item.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Audit Log')} />

            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <div>
                    <h1 className="text-2xl font-bold">{t('Audit Log')}</h1>
                    <p className="text-muted-foreground">
                        {t('Who changed what, sign-in activity, and exports or views of sensitive records. Entries cannot be edited or deleted.')}
                    </p>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    <form onSubmit={onSearch} className="flex items-center gap-2">
                        <Input
                            type="search"
                            placeholder={t('Search description, person or IP…')}
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            className="w-72"
                        />
                        <Button type="submit" variant="outline" size="sm" aria-label={t('Search')}>
                            <Search className="h-4 w-4" />
                        </Button>
                    </form>
                    {filterSelect('category', 'All categories', options.categories.map((c) => ({ value: c, label: t(CATEGORY_LABELS[c] ?? c) })))}
                    {filterSelect('event', 'All actions', options.events.map((e) => ({ value: e, label: t(eventLabel(e)) })))}
                    {filterSelect('type', 'All record types', options.types)}
                    {filterSelect('user_id', 'Everyone', options.users)}
                    <Input type="date" className="w-40" aria-label={t('From')} value={filters.from ?? ''} onChange={(e) => apply({ from: e.target.value })} />
                    <Input type="date" className="w-40" aria-label={t('To')} value={filters.to ?? ''} onChange={(e) => apply({ to: e.target.value })} />
                    {hasFilters && (
                        <Button variant="outline" onClick={() => router.get('/admin/audit-log')}>
                            {t('Clear Filters')}
                        </Button>
                    )}
                </div>

                {filters.record_id && (
                    <p className="text-sm text-muted-foreground">
                        {t('Showing history for one record.')}{' '}
                        <button type="button" className="underline" onClick={() => apply({ record_id: undefined })}>
                            {t('Show all')}
                        </button>
                    </p>
                )}

                <div className="overflow-hidden rounded-lg border bg-white shadow-sm dark:border-gray-700 dark:bg-black">
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-gray-200 text-sm dark:divide-gray-700">
                            <thead className="bg-gray-50 dark:bg-gray-800">
                                <tr className="text-start text-xs font-medium tracking-wider text-gray-500 uppercase dark:text-gray-300">
                                    <th className="w-8 px-3 py-3" />
                                    <th className="px-3 py-3 text-start">{t('When')}</th>
                                    <th className="px-3 py-3 text-start">{t('Who')}</th>
                                    <th className="px-3 py-3 text-start">{t('Category')}</th>
                                    <th className="px-3 py-3 text-start">{t('Action')}</th>
                                    <th className="px-3 py-3 text-start">{t('Record')}</th>
                                    <th className="px-3 py-3 text-start">{t('IP address')}</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-200 dark:divide-gray-700">
                                {logs.data.length === 0 && (
                                    <tr>
                                        <td colSpan={7} className="px-3 py-10 text-center text-muted-foreground">
                                            {t('No audit entries match these filters.')}
                                        </td>
                                    </tr>
                                )}
                                {logs.data.map((log) => {
                                    const hasDetail = Boolean((log.changes && Object.keys(log.changes).length) || (log.metadata && Object.keys(log.metadata).length));
                                    const isOpen = expanded === log.id;

                                    return (
                                        <Fragment key={log.id}>
                                            <tr className={hasDetail ? 'cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-900' : undefined} onClick={() => hasDetail && setExpanded(isOpen ? null : log.id)}>
                                                <td className="px-3 py-2">
                                                    {hasDetail && (
                                                        <button type="button" aria-expanded={isOpen} aria-label={t('Show details')} onClick={(e) => { e.stopPropagation(); setExpanded(isOpen ? null : log.id); }}>
                                                            {isOpen ? <ChevronDown className="h-4 w-4" /> : <ChevronRight className="h-4 w-4" />}
                                                        </button>
                                                    )}
                                                </td>
                                                <td className="px-3 py-2 whitespace-nowrap tabular-nums">{formatDateTime(log.created_at)}</td>
                                                <td className="px-3 py-2">
                                                    {log.user_name ?? t('System')}
                                                    {log.source && log.source !== 'web' && <span className="ms-1 text-xs text-muted-foreground">({log.source})</span>}
                                                </td>
                                                <td className="px-3 py-2">
                                                    <Badge variant="outline" className={`border-0 ${categoryBadgeClass[log.category]}`}>
                                                        {t(CATEGORY_LABELS[log.category] ?? log.category)}
                                                    </Badge>
                                                </td>
                                                <td className="px-3 py-2 whitespace-nowrap">{t(eventLabel(log.event))}</td>
                                                <td className="px-3 py-2">{log.description ?? (log.type_label ? `${log.type_label} #${log.auditable_id}` : '—')}</td>
                                                <td className="px-3 py-2 font-mono text-xs text-muted-foreground">{log.ip_address ?? '—'}</td>
                                            </tr>
                                            {isOpen && (
                                                <tr className="bg-gray-50 dark:bg-gray-900">
                                                    <td />
                                                    <td colSpan={6} className="space-y-3 px-3 py-3">
                                                        <AuditChanges changes={log.changes} />
                                                        <MetadataList metadata={log.metadata} />
                                                        {log.type && log.auditable_id && !filters.record_id && (
                                                            <Link className="text-sm underline" href={`/admin/audit-log?type=${log.type}&record_id=${log.auditable_id}`}>
                                                                {t('All history for this record')}
                                                            </Link>
                                                        )}
                                                    </td>
                                                </tr>
                                            )}
                                        </Fragment>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>

                    {logs.last_page > 1 && (
                        <div className="flex flex-wrap items-center justify-between gap-2 border-t px-4 py-3 dark:border-gray-700">
                            <p className="text-sm text-muted-foreground">
                                {logs.from}–{logs.to} {t('of')} {logs.total}
                            </p>
                            <nav className="flex flex-wrap gap-1">
                                {logs.links.map((link, index) =>
                                    link.url ? (
                                        <Link
                                            key={index}
                                            href={link.url}
                                            preserveScroll
                                            className={`rounded border px-3 py-1 text-sm ${link.active ? 'border-primary bg-primary text-primary-foreground' : 'hover:bg-muted'}`}
                                            dangerouslySetInnerHTML={{ __html: link.label }}
                                        />
                                    ) : (
                                        <span key={index} className="rounded border px-3 py-1 text-sm text-muted-foreground" dangerouslySetInnerHTML={{ __html: link.label }} />
                                    ),
                                )}
                            </nav>
                        </div>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
