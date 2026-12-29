import { Badge } from '@/components/ui/badge';
import { useTranslation } from '@/hooks/use-translation';
import { CreditCard, Landmark, Plus } from 'lucide-react';

/** A card or bank account kept by the payment processor (SavedPaymentMethod::summary()). */
export interface SavedMethod {
    id: number;
    type: 'card' | 'bank';
    name: string;
    expires: string | null;
    expired: boolean;
    is_default: boolean;
}

/** A calendar date ("2026-12-21"), shown without shifting it into the browser's time zone. */
export function formatDay(date: string | null) {
    return date ? new Date(`${date}T00:00:00`).toLocaleDateString(undefined, { year: 'numeric', month: 'long', day: 'numeric' }) : '';
}

export function SavedMethodLabel({ method }: { method: SavedMethod }) {
    const { t } = useTranslation();
    const Icon = method.type === 'bank' ? Landmark : CreditCard;

    return (
        <span className="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
            <Icon className="h-4 w-4 shrink-0" />
            <span className="font-medium">{method.name}</span>
            {method.expires && (
                <span className={`text-sm ${method.expired ? 'text-red-600 dark:text-red-400' : 'opacity-70'}`}>
                    {method.expired ? t('expired :date', { date: method.expires }) : t('expires :date', { date: method.expires })}
                </span>
            )}
            {method.is_default && <Badge variant="secondary">{t('Default')}</Badge>}
        </span>
    );
}

/** Choose a saved method to pay with, or null for one that isn't saved. */
export function SavedMethodPicker({ methods, value, onChange }: { methods: SavedMethod[]; value: number | null; onChange: (id: number | null) => void }) {
    const { t } = useTranslation();
    const row = (id: number | null, content: React.ReactNode) => (
        <label
            key={id ?? 'new'}
            className={`flex cursor-pointer items-center gap-3 rounded-md border px-3 py-2 ${value === id ? 'border-blue-600 ring-1 ring-blue-600' : 'border-gray-300 hover:border-blue-400'}`}
        >
            <input type="radio" name="saved_method" checked={value === id} onChange={() => onChange(id)} />
            {content}
        </label>
    );

    return (
        <div role="radiogroup" aria-label={t('Payment Method')} className="space-y-2">
            {methods.map((m) => row(m.id, <SavedMethodLabel method={m} />))}
            {row(
                null,
                <span className="flex items-center gap-2">
                    <Plus className="h-4 w-4" />
                    {t('Use a different payment method')}
                </span>,
            )}
        </div>
    );
}
