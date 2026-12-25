import SlotEditor from '@/components/sign-ups/slot-editor';
import { type SheetOptions, type Slot, type SlotDraft } from '@/components/sign-ups/types';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTranslation } from '@/hooks/use-translation';

const NONE = 'none';

/** The sign-up part of a form being edited. */
export interface SheetDraft {
    slots: SlotDraft[];
    gl_account_id: number | null;
    /** Blank for no reminder. */
    reminder_days: string;
    note_id: number | null;
}

export const newSheet = (noteId: number | null = null): SheetDraft => ({ slots: [], gl_account_id: null, reminder_days: '2', note_id: noteId });

export function slotDrafts(slots: (Slot & { is_taken: boolean })[]): SlotDraft[] {
    return slots.map((slot) => ({
        ...slot,
        key: String(slot.id),
        start_time: slot.start_time ?? '',
        price: Number(slot.price) > 0 ? slot.price : '',
    }));
}

interface Props extends SheetOptions {
    value: SheetDraft;
    onChange: (changes: Partial<SheetDraft>) => void;
    errors: Record<string, string>;
}

export default function SheetSettings({ value, onChange, errors, glAccounts, careAlerts }: Readonly<Props>) {
    const { t } = useTranslation();
    const hiddenAlert = value.note_id !== null && !careAlerts.some((alert) => alert.id === value.note_id);
    const toId = (choice: string) => (choice === NONE ? null : Number(choice));

    return (
        <>
            <Card>
                <CardHeader>
                    <CardTitle>{t('Slots')}</CardTitle>
                    <CardDescription>{t('The dates members can sign up for')}</CardDescription>
                </CardHeader>
                <CardContent>
                    <SlotEditor value={value.slots} onChange={(slots) => onChange({ slots })} errors={errors} />
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>{t('Sign-up Settings')}</CardTitle>
                </CardHeader>
                <CardContent className="space-y-4">
                    <div className="space-y-1">
                        <Label htmlFor="gl_account_id">{t('GL account for paid slots')}</Label>
                        <Select value={value.gl_account_id ? String(value.gl_account_id) : NONE} onValueChange={(v) => onChange({ gl_account_id: toId(v) })}>
                            <SelectTrigger id="gl_account_id"><SelectValue /></SelectTrigger>
                            <SelectContent>
                                <SelectItem value={NONE}>{t('None')}</SelectItem>
                                {glAccounts.map((a) => <SelectItem key={a.id} value={String(a.id)}>{a.account_code} - {a.account_name}</SelectItem>)}
                            </SelectContent>
                        </Select>
                        <p className="text-xs text-muted-foreground">{t('Needed if any slot has a price. Members are invoiced when they sign up.')}</p>
                        {errors.gl_account_id && <p className="text-sm text-red-600">{errors.gl_account_id}</p>}
                    </div>

                    <div className="space-y-1">
                        <Label htmlFor="reminder_days">{t('Email a reminder this many days before')}</Label>
                        <Input id="reminder_days" type="number" min="0" max="60" className="w-28" value={value.reminder_days} onChange={(e) => onChange({ reminder_days: e.target.value })} />
                        <p className="text-xs text-muted-foreground">{t('Leave blank for no reminder.')}</p>
                        {errors.reminder_days && <p className="text-sm text-red-600">{errors.reminder_days}</p>}
                    </div>

                    <div className="space-y-1">
                        <Label htmlFor="note_id">{t('Member care alert')}</Label>
                        <Select value={value.note_id ? String(value.note_id) : NONE} onValueChange={(v) => onChange({ note_id: toId(v) })}>
                            <SelectTrigger id="note_id"><SelectValue /></SelectTrigger>
                            <SelectContent>
                                <SelectItem value={NONE}>{t('None')}</SelectItem>
                                {hiddenAlert && <SelectItem value={String(value.note_id)}>{t("An alert you don't have access to")}</SelectItem>}
                                {careAlerts.map((a) => (
                                    <SelectItem key={a.id} value={String(a.id)}>{[a.member, a.alert, a.name].filter(Boolean).join(' · ')}</SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <p className="text-xs text-muted-foreground">
                            {t("For meal trains. Members never see the alert, only this sheet's name and description, so check what those say about the family.")}
                        </p>
                        {errors.note_id && <p className="text-sm text-red-600">{errors.note_id}</p>}
                    </div>
                </CardContent>
            </Card>
        </>
    );
}
