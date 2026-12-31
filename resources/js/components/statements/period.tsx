import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';

export interface Period {
    from: string;
    to: string;
}

/** Common periods, worked out from the synagogue's own date (YYYY-MM-DD). */
function presets(today: string): { title: string; period: Period }[] {
    const year = Number(today.slice(0, 4));
    const month = Number(today.slice(5, 7));
    const quarter = Math.floor((month - 1) / 3); // 0 to 3
    const lastQuarter = quarter === 0 ? 3 : quarter - 1;
    const lastQuarterYear = quarter === 0 ? year - 1 : year;

    return [
        { title: 'This year', period: { from: `${year}-01-01`, to: today } },
        {
            title: 'Last quarter',
            period: {
                from: `${lastQuarterYear}-${['01', '04', '07', '10'][lastQuarter]}-01`,
                to: `${lastQuarterYear}-${['03-31', '06-30', '09-30', '12-31'][lastQuarter]}`,
            },
        },
        { title: 'Last year', period: { from: `${year - 1}-01-01`, to: `${year - 1}-12-31` } },
    ];
}

export function PeriodFields({ period, today, onChange }: Readonly<{ period: Period; today: string; onChange: (period: Period) => void }>) {
    const { t } = useTranslation();

    return (
        <div className="flex flex-wrap items-end gap-3">
            <div className="space-y-1">
                <Label htmlFor="statement-from">{t('From')}</Label>
                <Input id="statement-from" type="date" value={period.from} max={period.to} onChange={(e) => onChange({ ...period, from: e.target.value })} />
            </div>
            <div className="space-y-1">
                <Label htmlFor="statement-to">{t('To')}</Label>
                <Input id="statement-to" type="date" value={period.to} min={period.from} onChange={(e) => onChange({ ...period, to: e.target.value })} />
            </div>
            <div className="flex gap-1">
                {presets(today).map((p) => (
                    <Button key={p.title} type="button" variant="ghost" size="sm" onClick={() => onChange(p.period)}>
                        {t(p.title)}
                    </Button>
                ))}
            </div>
        </div>
    );
}
