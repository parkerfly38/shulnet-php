import { Badge } from '@/components/ui/badge';
import { useTranslation } from '@/hooks/use-translation';

export const selectClass =
    'w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-950';

export interface RunSummary {
    rows: number;
    created: number;
    updated: number;
    skipped: number;
    failed: number;
    errors: { line: number; source_id: string | null; message: string }[];
    errors_truncated: boolean;
    unmapped: Record<string, string[]>;
}

const statusLabels: Record<string, string> = {
    uploaded: 'Needs dry run',
    dry_run: 'Ready to import',
    committed: 'Imported',
};

const statusClasses: Record<string, string> = {
    uploaded: 'bg-gray-100 text-gray-800 dark:bg-gray-800 dark:text-gray-200',
    dry_run: 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-300',
    committed: 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300',
};

export function StatusBadge({ status }: Readonly<{ status: string }>) {
    const { t } = useTranslation();

    return <Badge className={statusClasses[status]}>{t(statusLabels[status] ?? status)}</Badge>;
}

/** Counts, rejected rows and unmapped values from a dry run or an import. */
export function SummaryPanel({ summary, fieldLabels }: Readonly<{ summary: RunSummary; fieldLabels: Record<string, string> }>) {
    const { t } = useTranslation();
    const counts: [string, number, string][] = [
        ['Rows', summary.rows, ''],
        ['Created', summary.created, 'text-green-700 dark:text-green-400'],
        ['Updated', summary.updated, 'text-blue-700 dark:text-blue-400'],
        ['Already imported', summary.skipped, 'text-muted-foreground'],
        ['Rejected', summary.failed, summary.failed > 0 ? 'text-red-700 dark:text-red-400' : ''],
    ];
    const unmapped = Object.entries(summary.unmapped ?? {}).filter(([, values]) => values.length > 0);

    return (
        <div className="space-y-4">
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-5">
                {counts.map(([label, value, className]) => (
                    <div key={label} className="rounded-md border p-3">
                        <div className="text-xs text-muted-foreground">{t(label)}</div>
                        <div className={`text-2xl font-semibold ${className}`}>{value}</div>
                    </div>
                ))}
            </div>

            {unmapped.length > 0 && (
                <div className="rounded-md border border-yellow-200 bg-yellow-50 p-3 text-sm dark:border-yellow-900 dark:bg-yellow-900/20">
                    <p className="font-medium">{t('Values with no mapping')}</p>
                    <ul className="mt-1 list-disc ps-5">
                        {unmapped.map(([field, values]) => (
                            <li key={field}>
                                <span className="font-medium">{t(fieldLabels[field] ?? field)}:</span> {values.join(', ')}
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            {summary.errors.length > 0 && (
                <div className="overflow-x-auto">
                    <table className="min-w-full text-sm">
                        <thead>
                            <tr className="border-b text-muted-foreground">
                                <th className="py-2 pe-4 text-start font-medium">{t('Line')}</th>
                                <th className="py-2 pe-4 text-start font-medium">{t('Source ID')}</th>
                                <th className="py-2 text-start font-medium">{t('Problem')}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {summary.errors.map((error, index) => (
                                <tr key={index} className="border-b last:border-0">
                                    <td className="py-1 pe-4">{error.line}</td>
                                    <td className="py-1 pe-4">{error.source_id}</td>
                                    <td className="py-1 text-red-700 dark:text-red-400">{error.message}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {summary.errors_truncated && <p className="mt-2 text-xs text-muted-foreground">{t('Only the first 200 problems are listed.')}</p>}
                </div>
            )}
        </div>
    );
}
