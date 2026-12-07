import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { Link, usePage } from '@inertiajs/react';
import { ChevronDown, ChevronRight, History } from 'lucide-react';
import { useEffect, useState } from 'react';
import { AuditChanges } from './audit-changes';
import { type AuditEntry, eventLabel, formatDateTime } from './types';

interface RecordHistoryProps {
    /** Short audited type, e.g. "invoice" or "deed" (see AuditLog::auditableTypes()). */
    type: string;
    id: number;
    className?: string;
}

/** Change history for one record. Renders nothing for users without the audit permission. */
export function RecordHistory({ type, id, className }: RecordHistoryProps) {
    const { t } = useTranslation();
    const { auth } = usePage().props as { auth?: { user?: { permissions?: string[] } } };
    const canAudit = auth?.user?.permissions?.includes('audit') ?? false;
    const [entries, setEntries] = useState<AuditEntry[] | null>(null);
    const [error, setError] = useState(false);
    const [open, setOpen] = useState<number | null>(null);

    useEffect(() => {
        if (!canAudit) return;

        const controller = new AbortController();
        fetch(`/admin/audit-log/record?type=${encodeURIComponent(type)}&id=${id}`, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        })
            .then((res) => (res.ok ? res.json() : Promise.reject(res)))
            .then((body) => setEntries(body.data))
            .catch((e) => {
                if (e?.name !== 'AbortError') setError(true);
            });

        return () => controller.abort();
    }, [canAudit, type, id]);

    if (!canAudit) {
        return null;
    }

    return (
        <section className={className ?? 'rounded-lg border bg-white p-6 shadow-sm dark:border-gray-700 dark:bg-black'}>
            <div className="mb-4 flex items-center justify-between gap-2">
                <h2 className="flex items-center gap-2 text-lg font-semibold">
                    <History className="h-5 w-5" />
                    {t('History')}
                </h2>
                <Button variant="ghost" size="sm" asChild>
                    <Link href={`/admin/audit-log?type=${encodeURIComponent(type)}&record_id=${id}`}>{t('Full log')}</Link>
                </Button>
            </div>

            {error && <p className="text-sm text-destructive">{t('History could not be loaded.')}</p>}
            {!error && entries === null && <p className="text-sm text-muted-foreground">{t('Loading…')}</p>}
            {entries?.length === 0 && <p className="text-sm text-muted-foreground">{t('No recorded changes yet.')}</p>}

            {entries && entries.length > 0 && (
                <ol className="space-y-2">
                    {entries.map((entry) => {
                        const expandable = entry.changes && Object.keys(entry.changes).length > 0;
                        const isOpen = open === entry.id;

                        return (
                            <li key={entry.id} className="text-sm">
                                <button
                                    type="button"
                                    className="flex w-full items-start gap-1 text-start disabled:cursor-default"
                                    onClick={() => setOpen(isOpen ? null : entry.id)}
                                    disabled={!expandable}
                                    aria-expanded={expandable ? isOpen : undefined}
                                >
                                    {expandable ? (
                                        isOpen ? <ChevronDown className="mt-0.5 h-4 w-4 shrink-0" /> : <ChevronRight className="mt-0.5 h-4 w-4 shrink-0" />
                                    ) : (
                                        <span className="w-4 shrink-0" />
                                    )}
                                    <span>
                                        <span className="font-medium">{t(eventLabel(entry.event))}</span>{' '}
                                        {t('by')} {entry.user_name ?? t('System')}
                                        <span className="block text-xs text-muted-foreground">{formatDateTime(entry.created_at)}</span>
                                    </span>
                                </button>
                                {isOpen && (
                                    <div className="ms-5 mt-2">
                                        <AuditChanges changes={entry.changes} />
                                    </div>
                                )}
                            </li>
                        );
                    })}
                </ol>
            )}
        </section>
    );
}
