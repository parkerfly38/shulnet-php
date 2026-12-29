import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';
import { useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';
import { METHOD_LABELS } from './shared';

export interface Account {
    id: number;
    name: string;
    type: string;
}

export interface ChosenAccounts {
    deposits: Record<string, number>;
    unassigned: number | null;
}

interface Props {
    accounts: Account[];
    methods: string[];
    chosen: ChosenAccounts;
}

/** Where money lands, by payment method, and where income with no account of its own goes. */
export default function AccountsForm({ accounts, methods, chosen }: Readonly<Props>) {
    const { t } = useTranslation();
    const form = useForm({
        deposits: Object.fromEntries(['default', ...methods].map((method) => [method, String(chosen.deposits[method] ?? '')])),
        unassigned: String(chosen.unassigned ?? ''),
    });
    const errors = form.errors as Record<string, string | undefined>;
    const assets = accounts.filter((account) => account.type === 'asset');
    const income = accounts.filter((account) => ['revenue', 'liability'].includes(account.type));

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put('/admin/gl-batch/accounts', { preserveScroll: true });
    };

    const choice = (id: string, label: string, options: Account[], blank: string, value: string, onChange: (value: string) => void) => (
        <div key={id} className="space-y-1">
            <Label htmlFor={id}>{label}</Label>
            <select
                id={id}
                className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                value={value}
                onChange={(e) => onChange(e.target.value)}
            >
                <option value="">{blank}</option>
                {options.map((account) => (
                    <option key={account.id} value={account.id}>
                        {account.name}
                    </option>
                ))}
            </select>
            {errors[id] && <p className="text-sm text-destructive">{errors[id]}</p>}
        </div>
    );
    const deposit = (method: string, label: string, blank: string) =>
        choice(`deposits.${method}`, label, assets, blank, form.data.deposits[method], (value) =>
            form.setData('deposits', { ...form.data.deposits, [method]: value }),
        );

    return (
        <form onSubmit={submit} className="space-y-4">
            <div className="grid gap-4 md:grid-cols-2">
                {deposit('default', t('Money is deposited to'), t('Choose an account'))}
                {choice('unassigned', t('Income with no GL account goes to'), income, t('Stop and ask me to fix it'), form.data.unassigned, (value) =>
                    form.setData('unassigned', value),
                )}
            </div>
            <p className="text-sm text-muted-foreground">
                {t('Choose a bank, Undeposited Funds or clearing account, not Accounts Receivable. Only asset accounts are listed.')}
            </p>
            <details>
                <summary className="cursor-pointer text-sm font-medium">{t('Different accounts for some payment methods')}</summary>
                <div className="mt-3 grid gap-4 md:grid-cols-3">
                    {methods.map((method) => deposit(method, t(METHOD_LABELS[method] ?? method), t('Same as above')))}
                </div>
            </details>
            <Button type="submit" variant="outline" disabled={form.processing}>
                {t('Save accounts')}
            </Button>
        </form>
    );
}
