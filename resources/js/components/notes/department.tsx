import { Badge } from '@/components/ui/badge';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTranslation } from '@/hooks/use-translation';

export interface DepartmentOption {
    value: string;
    label: string;
}

/** Form value for a general synagogue note (stored as no department). */
export const GENERAL_DEPARTMENT = 'general';

const LABELS: Record<string, string> = {
    school: 'School',
    cemetery: 'Cemetery',
    gabbai: 'Gabbai',
};

export function DepartmentSelect({
    value,
    onChange,
    departments,
    error,
}: {
    value: string;
    onChange: (value: string) => void;
    departments: DepartmentOption[];
    error?: string;
}) {
    const { t } = useTranslation();

    return (
        <div className="space-y-2">
            <Label htmlFor="department">{t('Department')}</Label>
            <Select value={value} onValueChange={onChange}>
                <SelectTrigger id="department" className={error ? 'border-red-500' : ''}>
                    <SelectValue placeholder={t('Select department')} />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value={GENERAL_DEPARTMENT}>{t('General (synagogue office)')}</SelectItem>
                    {departments.map((department) => (
                        <SelectItem key={department.value} value={department.value}>
                            {t(department.label)}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <p className="text-muted-foreground text-xs">
                {t('General notes are visible to synagogue administrators. Department notes are visible to that department.')}
            </p>
            {error && <p className="text-sm text-red-500">{error}</p>}
        </div>
    );
}

export function DepartmentBadge({ department, showGeneral = false }: { department?: string | null; showGeneral?: boolean }) {
    const { t } = useTranslation();

    if (!department) {
        return showGeneral ? <Badge variant="outline">{t('General')}</Badge> : null;
    }

    return <Badge variant="secondary">{t(LABELS[department] ?? department)}</Badge>;
}
