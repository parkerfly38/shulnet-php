import { addDays, type SlotDraft } from '@/components/sign-ups/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';
import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';

interface Props {
    value: SlotDraft[];
    onChange: (slots: SlotDraft[]) => void;
    /** Validation messages by field, such as "slots.0.date". */
    errors: Record<string, string>;
}

const MAX_AT_ONCE = 100;

export default function SlotEditor({ value, onChange, errors }: Readonly<Props>) {
    const { t } = useTranslation();
    const [draft, setDraft] = useState({ label: '', date: '', start_time: '', price: '', count: '1', every: '7' });

    const count = Math.min(MAX_AT_ONCE, Math.max(1, Number.parseInt(draft.count, 10) || 1));
    const every = Math.max(0, Number.parseInt(draft.every, 10) || 0);
    const canAdd = draft.label.trim() !== '' && draft.date !== '';

    const add = () => {
        const added = Array.from({ length: count }, (_, i): SlotDraft => ({
            key: crypto.randomUUID?.() ?? `${Date.now()}-${i}-${Math.random()}`,
            id: null,
            label: draft.label.trim(),
            date: addDays(draft.date, i * every),
            start_time: draft.start_time,
            price: draft.price,
            is_taken: false,
        }));
        onChange([...value, ...added]);
    };

    const update = (key: string, changes: Partial<SlotDraft>) => onChange(value.map((slot) => (slot.key === key ? { ...slot, ...changes } : slot)));

    return (
        <div className="space-y-4">
            <div className="space-y-3 rounded-lg border bg-muted/30 p-4">
                <div className="grid gap-3 sm:grid-cols-2">
                    <div className="space-y-1 sm:col-span-2">
                        <Label htmlFor="slot-label">{t('What people sign up for')}</Label>
                        <Input id="slot-label" value={draft.label} placeholder={t('Dinner, Kiddush sponsor, Leading the class...')}
                            onChange={(e) => setDraft({ ...draft, label: e.target.value })} />
                    </div>
                    <div className="space-y-1">
                        <Label htmlFor="slot-date">{t('First date')}</Label>
                        <Input id="slot-date" type="date" value={draft.date} onChange={(e) => setDraft({ ...draft, date: e.target.value })} />
                    </div>
                    <div className="space-y-1">
                        <Label htmlFor="slot-time">{t('Time (optional)')}</Label>
                        <Input id="slot-time" type="time" value={draft.start_time} onChange={(e) => setDraft({ ...draft, start_time: e.target.value })} />
                    </div>
                    <div className="space-y-1">
                        <Label htmlFor="slot-price">{t('Price (optional)')}</Label>
                        <Input id="slot-price" type="number" min="0" step="0.01" value={draft.price} onChange={(e) => setDraft({ ...draft, price: e.target.value })} />
                    </div>
                    <div className="grid grid-cols-2 gap-3">
                        <div className="space-y-1">
                            <Label htmlFor="slot-count">{t('How many')}</Label>
                            <Input id="slot-count" type="number" min="1" max={MAX_AT_ONCE} value={draft.count} onChange={(e) => setDraft({ ...draft, count: e.target.value })} />
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="slot-every">{t('Days apart')}</Label>
                            <Input id="slot-every" type="number" min="0" value={draft.every} onChange={(e) => setDraft({ ...draft, every: e.target.value })} />
                        </div>
                    </div>
                </div>
                <p className="text-xs text-muted-foreground">
                    {t('Each slot is for one person. For a weekly series use 7 days apart, and for several people on one day use 0.')}
                </p>
                <Button type="button" variant="outline" size="sm" disabled={!canAdd} onClick={add}>
                    <Plus className="me-2 h-4 w-4" />
                    {count > 1 ? t('Add :count slots', { count }) : t('Add slot')}
                </Button>
            </div>

            {errors.slots && <p className="text-sm text-red-600">{errors.slots}</p>}

            {value.length === 0 ? (
                <p className="py-4 text-center text-sm text-muted-foreground">{t('No slots yet.')}</p>
            ) : (
                <ul className="space-y-2">
                    {value.map((slot, index) => {
                        const problems = ['label', 'date', 'start_time', 'price'].map((field) => errors[`slots.${index}.${field}`]).filter(Boolean);
                        return (
                            <li key={slot.key} className="rounded-lg border p-2">
                                <div className="flex flex-wrap items-center gap-2">
                                    <Input className="min-w-40 flex-1" aria-label={t('What people sign up for')} value={slot.label} disabled={slot.is_taken}
                                        onChange={(e) => update(slot.key, { label: e.target.value })} />
                                    <Input className="w-38" type="date" aria-label={t('Date')} value={slot.date} disabled={slot.is_taken}
                                        onChange={(e) => update(slot.key, { date: e.target.value })} />
                                    <Input className="w-30" type="time" aria-label={t('Time')} value={slot.start_time} disabled={slot.is_taken}
                                        onChange={(e) => update(slot.key, { start_time: e.target.value })} />
                                    <Input className="w-24" type="number" min="0" step="0.01" aria-label={t('Price')} placeholder={t('Free')} value={slot.price} disabled={slot.is_taken}
                                        onChange={(e) => update(slot.key, { price: e.target.value })} />
                                    {slot.is_taken ? (
                                        <Badge variant="secondary">{t('Taken')}</Badge>
                                    ) : (
                                        <Button type="button" variant="ghost" size="sm" aria-label={t('Remove slot')} onClick={() => onChange(value.filter((s) => s.key !== slot.key))}>
                                            <Trash2 className="h-4 w-4" />
                                        </Button>
                                    )}
                                </div>
                                {problems.map((problem) => <p key={problem} className="mt-1 text-sm text-red-600">{problem}</p>)}
                            </li>
                        );
                    })}
                </ul>
            )}
            {value.some((slot) => slot.is_taken) && (
                <p className="text-xs text-muted-foreground">{t("Taken slots can't be changed. Free the slot on the sheet's page first.")}</p>
            )}
        </div>
    );
}
