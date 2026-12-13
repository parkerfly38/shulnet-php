import { FormEvent, useState } from 'react';
import { router } from '@inertiajs/react';
import { useTranslation } from '@/hooks/use-translation';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Dedication, DedicationFields, METHOD_LABELS, NewDonor, PersonOption, PersonPicker, SCHEDULE_LABELS, useMoney } from './shared';

type Errors = Record<string, string | undefined>;

const today = () => new Date().toISOString().slice(0, 10);
const noDedication: Dedication = { dedication_type: 'none', dedication_name: '', is_anonymous: false };

function useSubmit(onDone: () => void) {
    const [errors, setErrors] = useState<Errors>({});
    const [processing, setProcessing] = useState(false);

    const submit = (method: 'post' | 'put', url: string, data: Record<string, unknown>) => {
        setProcessing(true);
        router[method](url, data as never, {
            preserveScroll: true,
            onError: (e) => setErrors(e as Errors),
            onSuccess: () => {
                setErrors({});
                onDone();
            },
            onFinish: () => setProcessing(false),
        });
    };

    return { errors, processing, submit, setErrors };
}

function giverPayload(person: PersonOption | null, newDonor: NewDonor | null) {
    if (newDonor) return { new_donor: newDonor };
    if (person?.type === 'member') return { member_id: person.id };
    if (person?.type === 'donor') return { donor_id: person.id };
    return {};
}

function giverError(errors: Errors) {
    return errors.member_id ?? errors.donor_id ?? errors['new_donor.first_name'] ?? errors['new_donor.last_name'] ?? errors['new_donor.email'];
}

function MethodFields({
    method,
    setMethod,
    receivedOn,
    setReceivedOn,
    reference,
    setReference,
    errors,
}: {
    method: string;
    setMethod: (v: string) => void;
    receivedOn: string;
    setReceivedOn: (v: string) => void;
    reference: string;
    setReference: (v: string) => void;
    errors: Errors;
}) {
    const { t } = useTranslation();
    return (
        <div className="grid gap-3 sm:grid-cols-3">
            <div className="space-y-1">
                <Label>{t('Method')}</Label>
                <Select value={method} onValueChange={setMethod}>
                    <SelectTrigger>
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {Object.entries(METHOD_LABELS)
                            .filter(([k]) => k !== 'online')
                            .map(([k, v]) => (
                                <SelectItem key={k} value={k}>
                                    {t(v)}
                                </SelectItem>
                            ))}
                    </SelectContent>
                </Select>
            </div>
            <div className="space-y-1">
                <Label>{t('Received')}</Label>
                <Input type="date" max={today()} value={receivedOn} onChange={(e) => setReceivedOn(e.target.value)} />
                {errors.received_on && <p className="text-sm text-red-600">{errors.received_on}</p>}
            </div>
            <div className="space-y-1">
                <Label>{method === 'check' ? t('Check number') : t('Reference')}</Label>
                <Input value={reference} onChange={(e) => setReference(e.target.value)} />
            </div>
        </div>
    );
}

export function PledgeDialog({ campaignId, open, onOpenChange }: { campaignId: number; open: boolean; onOpenChange: (o: boolean) => void }) {
    const { t } = useTranslation();
    const [person, setPerson] = useState<PersonOption | null>(null);
    const [newDonor, setNewDonor] = useState<NewDonor | null>(null);
    const [amount, setAmount] = useState('');
    const [schedule, setSchedule] = useState('one_time');
    const [installments, setInstallments] = useState('12');
    const [firstDue, setFirstDue] = useState(today());
    const [notes, setNotes] = useState('');
    const [dedication, setDedication] = useState<Dedication>(noDedication);

    const reset = () => {
        setPerson(null);
        setNewDonor(null);
        setAmount('');
        setSchedule('one_time');
        setNotes('');
        setDedication(noDedication);
        onOpenChange(false);
    };
    const { errors, processing, submit } = useSubmit(reset);

    const onSubmit = (e: FormEvent) => {
        e.preventDefault();
        submit('post', `/admin/fundraising/${campaignId}/pledges`, {
            ...giverPayload(person, newDonor),
            amount,
            schedule,
            installments: schedule === 'one_time' ? null : installments,
            first_due_on: firstDue,
            notes,
            ...dedication,
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <form onSubmit={onSubmit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>{t('New pledge')}</DialogTitle>
                        <DialogDescription>{t("A member's pledge is billed on their invoices, one invoice per installment.")}</DialogDescription>
                    </DialogHeader>
                    <div className="space-y-1">
                        <Label>{t('Who')}</Label>
                        <PersonPicker value={person} onChange={setPerson} newDonor={newDonor} onNewDonorChange={setNewDonor} error={giverError(errors)} />
                    </div>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="space-y-1">
                            <Label>{t('Pledge amount')}</Label>
                            <Input type="number" min="1" step="0.01" value={amount} onChange={(e) => setAmount(e.target.value)} />
                            {errors.amount && <p className="text-sm text-red-600">{errors.amount}</p>}
                        </div>
                        <div className="space-y-1">
                            <Label>{t('Payment schedule')}</Label>
                            <Select value={schedule} onValueChange={setSchedule}>
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {Object.entries(SCHEDULE_LABELS).map(([k, v]) => (
                                        <SelectItem key={k} value={k}>
                                            {t(v)}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        {schedule !== 'one_time' && (
                            <div className="space-y-1">
                                <Label>{t('Number of payments')}</Label>
                                <Input type="number" min="1" max="120" value={installments} onChange={(e) => setInstallments(e.target.value)} />
                                {errors.installments && <p className="text-sm text-red-600">{errors.installments}</p>}
                            </div>
                        )}
                        <div className="space-y-1">
                            <Label>{schedule === 'one_time' ? t('Due') : t('First payment due')}</Label>
                            <Input type="date" value={firstDue} onChange={(e) => setFirstDue(e.target.value)} />
                        </div>
                    </div>
                    <DedicationFields value={dedication} onChange={setDedication} errors={errors} />
                    <div className="space-y-1">
                        <Label>{t('Notes')}</Label>
                        <Textarea rows={2} value={notes} onChange={(e) => setNotes(e.target.value)} />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            {t('Cancel')}
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {t('Save pledge')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export function GiftDialog({ campaignId, open, onOpenChange }: { campaignId: number; open: boolean; onOpenChange: (o: boolean) => void }) {
    const { t } = useTranslation();
    const [person, setPerson] = useState<PersonOption | null>(null);
    const [newDonor, setNewDonor] = useState<NewDonor | null>(null);
    const [amount, setAmount] = useState('');
    const [benefit, setBenefit] = useState('');
    const [method, setMethod] = useState('check');
    const [receivedOn, setReceivedOn] = useState(today());
    const [reference, setReference] = useState('');
    const [notes, setNotes] = useState('');
    const [dedication, setDedication] = useState<Dedication>(noDedication);

    const reset = () => {
        setPerson(null);
        setNewDonor(null);
        setAmount('');
        setBenefit('');
        setReference('');
        setNotes('');
        setDedication(noDedication);
        onOpenChange(false);
    };
    const { errors, processing, submit } = useSubmit(reset);

    const onSubmit = (e: FormEvent) => {
        e.preventDefault();
        submit('post', `/admin/fundraising/${campaignId}/gifts`, {
            ...giverPayload(person, newDonor),
            amount,
            benefit_value: benefit || 0,
            method,
            received_on: receivedOn,
            reference,
            notes,
            ...dedication,
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <form onSubmit={onSubmit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>{t('Record a gift')}</DialogTitle>
                        <DialogDescription>{t('For a gift with no pledge. To pay toward a pledge, use Record payment on the Pledges tab.')}</DialogDescription>
                    </DialogHeader>
                    <div className="space-y-1">
                        <Label>{t('From')}</Label>
                        <PersonPicker value={person} onChange={setPerson} newDonor={newDonor} onNewDonorChange={setNewDonor} error={giverError(errors)} />
                    </div>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="space-y-1">
                            <Label>{t('Amount')}</Label>
                            <Input type="number" min="0.01" step="0.01" value={amount} onChange={(e) => setAmount(e.target.value)} />
                            {errors.amount && <p className="text-sm text-red-600">{errors.amount}</p>}
                        </div>
                        <div className="space-y-1">
                            <Label>{t('Value of anything received (optional)')}</Label>
                            <Input type="number" min="0" step="0.01" value={benefit} onChange={(e) => setBenefit(e.target.value)} placeholder="0.00" />
                            <p className="text-xs text-muted-foreground">{t('Such as a dinner ticket. Subtracted on the tax receipt.')}</p>
                        </div>
                    </div>
                    <MethodFields method={method} setMethod={setMethod} receivedOn={receivedOn} setReceivedOn={setReceivedOn} reference={reference} setReference={setReference} errors={errors} />
                    <DedicationFields value={dedication} onChange={setDedication} errors={errors} />
                    <div className="space-y-1">
                        <Label>{t('Notes')}</Label>
                        <Textarea rows={2} value={notes} onChange={(e) => setNotes(e.target.value)} />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            {t('Cancel')}
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {t('Save gift')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export interface PledgeRow {
    id: number;
    giver: string;
    member_id: number | null;
    email: string | null;
    amount: number;
    paid: number;
    balance: number;
    schedule: string;
    installments: number;
    first_due_on: string;
    pledged_on: string;
    status: string;
    dedication_type: string;
    dedication_name: string | null;
    dedication: string | null;
    is_anonymous: boolean;
    notes: string | null;
}

export function PledgePaymentDialog({ pledge, onClose }: { pledge: PledgeRow | null; onClose: () => void }) {
    const { t } = useTranslation();
    const money = useMoney();
    const [amount, setAmount] = useState('');
    const [method, setMethod] = useState('check');
    const [receivedOn, setReceivedOn] = useState(today());
    const [reference, setReference] = useState('');
    const [notes, setNotes] = useState('');
    const { errors, processing, submit } = useSubmit(() => {
        setAmount('');
        setReference('');
        setNotes('');
        onClose();
    });

    if (!pledge) return null;

    const onSubmit = (e: FormEvent) => {
        e.preventDefault();
        submit('post', `/admin/fundraising/pledges/${pledge.id}/payments`, {
            amount: amount || pledge.balance,
            method,
            received_on: receivedOn,
            reference,
            notes,
        });
    };

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-xl">
                <form onSubmit={onSubmit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>{t('Record payment')}</DialogTitle>
                        <DialogDescription>
                            {pledge.giver} · {t('Remaining :amount', { amount: money(pledge.balance) })}
                            {pledge.member_id ? ` · ${t('Applied to their pledge invoices, oldest first.')}` : ''}
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-1">
                        <Label>{t('Amount')}</Label>
                        <Input type="number" min="0.01" step="0.01" max={pledge.balance} placeholder={pledge.balance.toFixed(2)} value={amount} onChange={(e) => setAmount(e.target.value)} />
                        {errors.amount && <p className="text-sm text-red-600">{errors.amount}</p>}
                    </div>
                    <MethodFields method={method} setMethod={setMethod} receivedOn={receivedOn} setReceivedOn={setReceivedOn} reference={reference} setReference={setReference} errors={errors} />
                    <div className="space-y-1">
                        <Label>{t('Notes')}</Label>
                        <Textarea rows={2} value={notes} onChange={(e) => setNotes(e.target.value)} />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            {t('Cancel')}
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {t('Record payment')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export interface GiftRow {
    id: number;
    giver: string;
    member_id: number | null;
    email: string | null;
    amount: number;
    benefit_value: number;
    received_on: string;
    method: string;
    reference: string | null;
    pledge_id: number | null;
    from_invoice: boolean;
    dedication: string | null;
    is_anonymous: boolean;
    thanked_at: string | null;
    notes: string | null;
}

export function EditGiftDialog({ gift, onClose }: { gift: GiftRow | null; onClose: () => void }) {
    const { t } = useTranslation();
    const [state, setState] = useState<{ id: number; benefit: string; reference: string; notes: string; thanked: boolean } | null>(null);
    const { errors, processing, submit } = useSubmit(onClose);

    if (!gift) return null;
    const form = state?.id === gift.id ? state : { id: gift.id, benefit: String(gift.benefit_value || ''), reference: gift.reference ?? '', notes: gift.notes ?? '', thanked: Boolean(gift.thanked_at) };
    const set = (patch: Partial<typeof form>) => setState({ ...form, ...patch });

    const onSubmit = (e: FormEvent) => {
        e.preventDefault();
        submit('put', `/admin/fundraising/gifts/${gift.id}`, {
            benefit_value: form.benefit || 0,
            reference: form.reference,
            notes: form.notes,
            thanked: form.thanked,
        });
    };

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-lg">
                <form onSubmit={onSubmit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>{t('Gift details')}</DialogTitle>
                        <DialogDescription>
                            {gift.giver} · {gift.received_on}
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-1">
                        <Label>{t('Value of anything received')}</Label>
                        <Input type="number" min="0" step="0.01" value={form.benefit} onChange={(e) => set({ benefit: e.target.value })} />
                        {errors.benefit_value && <p className="text-sm text-red-600">{errors.benefit_value}</p>}
                    </div>
                    <div className="space-y-1">
                        <Label>{t('Reference')}</Label>
                        <Input value={form.reference} onChange={(e) => set({ reference: e.target.value })} />
                    </div>
                    <div className="space-y-1">
                        <Label>{t('Notes')}</Label>
                        <Textarea rows={2} value={form.notes} onChange={(e) => set({ notes: e.target.value })} />
                    </div>
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox checked={form.thanked} onCheckedChange={(c) => set({ thanked: c === true })} />
                        {t('Thank-you sent')}
                    </label>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            {t('Cancel')}
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {t('Save')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
