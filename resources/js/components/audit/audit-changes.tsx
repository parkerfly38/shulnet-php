import { useTranslation } from '@/hooks/use-translation';
import { type AuditFieldChange, fieldLabel, REDACTED } from './types';

function Value({ value }: { value: unknown }) {
    const { t } = useTranslation();

    if (value === null || value === undefined || value === '') {
        return <span className="text-muted-foreground italic">{t('empty')}</span>;
    }
    if (value === REDACTED) {
        return <span className="text-muted-foreground italic">{t('hidden (sensitive)')}</span>;
    }

    return <span className="break-all">{String(value)}</span>;
}

/** Field-by-field before/after list for one audit entry. */
export function AuditChanges({ changes }: { changes: Record<string, AuditFieldChange> | null }) {
    const { t } = useTranslation();
    const entries = Object.entries(changes ?? {});

    if (entries.length === 0) {
        return null;
    }

    return (
        <table className="w-full text-sm">
            <thead>
                <tr className="text-muted-foreground text-start text-xs">
                    <th className="py-1 pe-3 text-start font-medium">{t('Field')}</th>
                    <th className="py-1 pe-3 text-start font-medium">{t('Before')}</th>
                    <th className="py-1 text-start font-medium">{t('After')}</th>
                </tr>
            </thead>
            <tbody>
                {entries.map(([field, change]) => (
                    <tr key={field} className="border-t align-top">
                        <td className="py-1 pe-3 font-medium whitespace-nowrap">{t(fieldLabel(field))}</td>
                        <td className="py-1 pe-3"><Value value={change.old} /></td>
                        <td className="py-1"><Value value={change.new} /></td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}
