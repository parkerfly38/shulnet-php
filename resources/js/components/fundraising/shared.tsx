import { useEffect, useRef, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { useTranslation } from '@/hooks/use-translation';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Checkbox } from '@/components/ui/checkbox';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { formatCurrency } from '@/lib/utils';

/** Formats money in the synagogue's currency from Settings. */
export function useMoney() {
    const { currency } = usePage().props as unknown as { currency?: string };
    return (amount: number | string | null | undefined) => formatCurrency(Number(amount ?? 0), currency || 'USD');
}

export function ProgressBar({ value, goal, className = '' }: { value: number; goal: number; className?: string }) {
    const percent = goal > 0 ? Math.min(100, Math.round((value / goal) * 100)) : 0;
    return (
        <div
            className={`h-3 w-full overflow-hidden rounded-full bg-gray-200 dark:bg-gray-800 ${className}`}
            role="progressbar"
            aria-valuenow={percent}
            aria-valuemin={0}
            aria-valuemax={100}
        >
            <div className="h-full rounded-full bg-gradient-to-r from-blue-700 to-blue-500 transition-all" style={{ width: `${percent}%` }} />
        </div>
    );
}

export const METHOD_LABELS: Record<string, string> = {
    online: 'Online',
    check: 'Check',
    cash: 'Cash',
    wire_transfer: 'Wire transfer',
    stock: 'Stock',
    other: 'Other',
};

export const SCHEDULE_LABELS: Record<string, string> = {
    one_time: 'One payment',
    monthly: 'Monthly',
    quarterly: 'Quarterly',
    annually: 'Yearly',
};

export interface PersonOption {
    type: 'member' | 'donor';
    id: number;
    label: string;
    email?: string | null;
}

export interface NewDonor {
    first_name: string;
    last_name: string;
    email: string;
    phone: string;
    address_line_1: string;
    city: string;
    state: string;
    zip: string;
}

export const emptyDonor: NewDonor = { first_name: '', last_name: '', email: '', phone: '', address_line_1: '', city: '', state: '', zip: '' };

/**
 * Pick a member or an existing donor by name, or enter someone new as a non-member donor.
 */
export function PersonPicker({
    value,
    onChange,
    newDonor,
    onNewDonorChange,
    error,
}: {
    value: PersonOption | null;
    onChange: (person: PersonOption | null) => void;
    newDonor: NewDonor | null;
    onNewDonorChange: (donor: NewDonor | null) => void;
    error?: string;
}) {
    const { t } = useTranslation();
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<PersonOption[]>([]);
    const timer = useRef<number | undefined>(undefined);

    const searching = query.trim().length >= 2;

    useEffect(() => {
        window.clearTimeout(timer.current);
        if (!searching) return;
        timer.current = window.setTimeout(() => {
            fetch(`/admin/fundraising/people?q=${encodeURIComponent(query)}`, { headers: { Accept: 'application/json' } })
                .then((r) => (r.ok ? r.json() : []))
                .then(setResults)
                .catch(() => setResults([]));
        }, 250);
        return () => window.clearTimeout(timer.current);
    }, [query, searching]);

    if (newDonor) {
        const set = (key: keyof NewDonor, v: string) => onNewDonorChange({ ...newDonor, [key]: v });
        return (
            <div className="space-y-3 rounded-md border p-3">
                <div className="flex items-center justify-between">
                    <span className="text-sm font-medium">{t('New non-member donor')}</span>
                    <button type="button" className="text-sm text-blue-600 hover:underline" onClick={() => onNewDonorChange(null)}>
                        {t('Search instead')}
                    </button>
                </div>
                <div className="grid grid-cols-2 gap-3">
                    <Input placeholder={t('First name')} value={newDonor.first_name} onChange={(e) => set('first_name', e.target.value)} />
                    <Input placeholder={t('Last name')} value={newDonor.last_name} onChange={(e) => set('last_name', e.target.value)} />
                    <Input placeholder={t('Email')} type="email" value={newDonor.email} onChange={(e) => set('email', e.target.value)} />
                    <Input placeholder={t('Phone')} value={newDonor.phone} onChange={(e) => set('phone', e.target.value)} />
                    <Input className="col-span-2" placeholder={t('Street address')} value={newDonor.address_line_1} onChange={(e) => set('address_line_1', e.target.value)} />
                    <Input placeholder={t('City')} value={newDonor.city} onChange={(e) => set('city', e.target.value)} />
                    <div className="grid grid-cols-2 gap-3">
                        <Input placeholder={t('State')} value={newDonor.state} onChange={(e) => set('state', e.target.value)} />
                        <Input placeholder={t('ZIP')} value={newDonor.zip} onChange={(e) => set('zip', e.target.value)} />
                    </div>
                </div>
                {error && <p className="text-sm text-red-600">{error}</p>}
            </div>
        );
    }

    if (value) {
        return (
            <div className="flex items-center justify-between rounded-md border px-3 py-2">
                <div>
                    <div className="font-medium">{value.label}</div>
                    <div className="text-xs text-muted-foreground">
                        {value.type === 'member' ? t('Member') : t('Non-member donor')}
                        {value.email ? ` · ${value.email}` : ''}
                    </div>
                </div>
                <button type="button" className="text-sm text-blue-600 hover:underline" onClick={() => onChange(null)}>
                    {t('Change')}
                </button>
            </div>
        );
    }

    return (
        <div className="space-y-2">
            <Input placeholder={t('Search members and donors by name or email')} value={query} onChange={(e) => setQuery(e.target.value)} autoFocus />
            {searching && results.length > 0 && (
                <ul className="max-h-56 overflow-y-auto rounded-md border">
                    {results.map((p) => (
                        <li key={`${p.type}-${p.id}`}>
                            <button
                                type="button"
                                className="flex w-full items-center justify-between px-3 py-2 text-start hover:bg-muted"
                                onClick={() => {
                                    onChange(p);
                                    setQuery('');
                                }}
                            >
                                <span>{p.label}</span>
                                <span className="text-xs text-muted-foreground">{p.type === 'member' ? t('Member') : t('Donor')}</span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            <button type="button" className="text-sm text-blue-600 hover:underline" onClick={() => onNewDonorChange({ ...emptyDonor })}>
                {t('+ Someone who is not a member')}
            </button>
            {error && <p className="text-sm text-red-600">{error}</p>}
        </div>
    );
}

export interface Dedication {
    dedication_type: string;
    dedication_name: string;
    is_anonymous: boolean;
}

export function DedicationFields({
    value,
    onChange,
    errors = {},
}: {
    value: Dedication;
    onChange: (v: Dedication) => void;
    errors?: Record<string, string | undefined>;
}) {
    const { t } = useTranslation();
    return (
        <div className="space-y-3">
            <div className="grid gap-3 sm:grid-cols-[180px_1fr]">
                <div className="space-y-1">
                    <Label>{t('Dedication')}</Label>
                    <Select value={value.dedication_type} onValueChange={(v) => onChange({ ...value, dedication_type: v })}>
                        <SelectTrigger>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="none">{t('None')}</SelectItem>
                            <SelectItem value="honor">{t('In honor of')}</SelectItem>
                            <SelectItem value="memory">{t('In memory of')}</SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                {value.dedication_type !== 'none' && (
                    <div className="space-y-1">
                        <Label>{t('Name')}</Label>
                        <Input value={value.dedication_name} onChange={(e) => onChange({ ...value, dedication_name: e.target.value })} />
                        {errors.dedication_name && <p className="text-sm text-red-600">{errors.dedication_name}</p>}
                    </div>
                )}
            </div>
            <label className="flex items-center gap-2 text-sm">
                <Checkbox checked={value.is_anonymous} onCheckedChange={(c) => onChange({ ...value, is_anonymous: c === true })} />
                {t('Anonymous (leave my name off public lists)')}
            </label>
        </div>
    );
}

export function StatCard({ label, value, hint }: { label: string; value: string; hint?: string }) {
    return (
        <div className="rounded-xl border bg-card p-4 shadow-sm">
            <div className="text-sm text-muted-foreground">{label}</div>
            <div className="mt-1 text-2xl font-bold">{value}</div>
            {hint && <div className="mt-1 text-xs text-muted-foreground">{hint}</div>}
        </div>
    );
}

export function StatusBadge({ status }: { status: string }) {
    const { t } = useTranslation();
    const styles: Record<string, string> = {
        active: 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300',
        draft: 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300',
        closed: 'bg-slate-200 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
        fulfilled: 'bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-300',
        cancelled: 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300',
    };
    const labels: Record<string, string> = { active: 'Active', draft: 'Draft', closed: 'Closed', fulfilled: 'Paid in full', cancelled: 'Cancelled' };
    return <span className={`inline-flex rounded-full px-2 py-0.5 text-xs font-medium ${styles[status] ?? styles.draft}`}>{t(labels[status] ?? status)}</span>;
}
