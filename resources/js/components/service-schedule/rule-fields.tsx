import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import { Trash2 } from 'lucide-react';
import { ANCHORS, DAY_TYPES, FIXED, type RuleDraft, weekdayName } from './rules';

interface Props {
    id: string;
    rule: RuleDraft;
    onChange: (rule: RuleDraft) => void;
    onRemove?: () => void;
    error: (field: string) => string | undefined;
}

const WEEKDAYS = [0, 1, 2, 3, 4, 5, 6];
const ROUND_TO = [1, 5, 10, 15, 30];

/** One time of a service: the days it is for, and a fixed time or one counted from a zman. */
export default function RuleFields({ id, rule, onChange, onRemove, error }: Readonly<Props>) {
    const { t, locale } = useTranslation();
    const set = (changes: Partial<RuleDraft>) => onChange({ ...rule, ...changes });
    const toggle = <T,>(list: T[], item: T, on: boolean) => (on ? [...list, item] : list.filter((i) => i !== item));
    const message = error('days') ?? error('time') ?? error('offset');

    return (
        <div className="space-y-4 rounded-lg border p-3">
            <fieldset>
                <legend className="mb-2 text-sm font-medium">{t('Days')}</legend>
                <div className="grid gap-2 sm:grid-cols-2">
                    {Object.entries(DAY_TYPES).map(([type, label]) => (
                        <label key={type} className="flex items-center gap-2 text-sm">
                            <Checkbox checked={rule.days.includes(type)} onCheckedChange={(on) => set({ days: toggle(rule.days, type, on === true) })} />
                            {t(label)}
                        </label>
                    ))}
                </div>
            </fieldset>

            <fieldset>
                <legend className="mb-2 text-sm font-medium">{t('Only on (leave blank for every day of the week)')}</legend>
                <div className="flex flex-wrap gap-3">
                    {WEEKDAYS.map((day) => (
                        <label key={day} className="flex items-center gap-1.5 text-sm">
                            <Checkbox
                                checked={rule.weekdays.includes(day)}
                                onCheckedChange={(on) => set({ weekdays: toggle(rule.weekdays, day, on === true).sort() })}
                            />
                            {weekdayName(day, locale, 'short')}
                        </label>
                    ))}
                </div>
            </fieldset>

            <div className="grid gap-3 sm:grid-cols-2">
                <div className="space-y-1">
                    <Label htmlFor={`${id}-anchor`}>{t('Time based on')}</Label>
                    <Select value={rule.anchor} onValueChange={(anchor) => set({ anchor })}>
                        <SelectTrigger id={`${id}-anchor`}>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {Object.entries(ANCHORS).map(([value, label]) => (
                                <SelectItem key={value} value={value}>
                                    {t(label)}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                {rule.anchor === FIXED ? (
                    <div className="space-y-1">
                        <Label htmlFor={`${id}-time`}>{t('Time')}</Label>
                        <Input id={`${id}-time`} type="time" value={rule.time ?? ''} onChange={(e) => set({ time: e.target.value })} />
                    </div>
                ) : (
                    <>
                        <div className="space-y-1">
                            <Label htmlFor={`${id}-offset`}>{t('Minutes')}</Label>
                            <div className="flex gap-2">
                                <Input
                                    id={`${id}-offset`}
                                    type="number"
                                    min="0"
                                    max="300"
                                    className="w-24"
                                    value={rule.minutes}
                                    onChange={(e) => set({ minutes: e.target.value })}
                                />
                                <Select value={rule.before ? 'before' : 'after'} onValueChange={(side) => set({ before: side === 'before' })}>
                                    <SelectTrigger aria-label={t('Before or after')}>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="before">{t('before')}</SelectItem>
                                        <SelectItem value="after">{t('after')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor={`${id}-round-to`}>{t('Round to')}</Label>
                            <Select value={String(rule.round_to)} onValueChange={(value) => set({ round_to: Number(value) })}>
                                <SelectTrigger id={`${id}-round-to`}>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {ROUND_TO.map((minutes) => (
                                        <SelectItem key={minutes} value={String(minutes)}>
                                            {minutes === 1 ? t('The exact minute') : t(':minutes minutes', { minutes })}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        {rule.round_to > 1 && (
                            <div className="space-y-1">
                                <Label htmlFor={`${id}-rounding`}>{t('Rounding')}</Label>
                                <Select value={rule.rounding} onValueChange={(rounding) => set({ rounding: rounding as RuleDraft['rounding'] })}>
                                    <SelectTrigger id={`${id}-rounding`}>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="nearest">{t('Nearest')}</SelectItem>
                                        <SelectItem value="down">{t('Always earlier')}</SelectItem>
                                        <SelectItem value="up">{t('Always later')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                        )}
                    </>
                )}
            </div>

            {message && <p className="text-sm text-destructive">{message}</p>}
            {onRemove && (
                <Button type="button" variant="ghost" size="sm" onClick={onRemove}>
                    <Trash2 className="h-4 w-4" aria-hidden />
                    {t('Remove this time')}
                </Button>
            )}
        </div>
    );
}
