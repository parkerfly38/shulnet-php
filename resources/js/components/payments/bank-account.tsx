import axios from 'axios';
import { Stripe } from '@stripe/stripe-js';
import { useTranslation } from '@/hooks/use-translation';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { CreditCard, Landmark } from 'lucide-react';

/**
 * Bank account (ACH) payments, shared by the member pay page and the public giving page.
 * Stripe: the bank is linked in Stripe's own window; this file only asks the server for a PaymentIntent and
 * hands back its id. Authorize.Net: the account is typed here and sent once to the server, which debits it
 * (eCheck) and keeps only the last four digits. See app/Services/Payments/README.md.
 */

export type PayMethod = 'card' | 'bank';

export interface EcheckAccount {
    account_name: string;
    routing_number: string;
    account_number: string;
    account_type: 'checking' | 'savings' | 'businessChecking';
}

export const emptyEcheckAccount: EcheckAccount = { account_name: '', routing_number: '', account_number: '', account_type: 'checking' };

/** Card or bank account, shown only when bank payments are turned on. */
export function PayMethodToggle({ value, onChange }: { value: PayMethod; onChange: (m: PayMethod) => void }) {
    const { t } = useTranslation();
    const option = (m: PayMethod, label: string, Icon: typeof CreditCard) => (
        <button
            type="button"
            role="radio"
            aria-checked={value === m}
            onClick={() => onChange(m)}
            className={`flex flex-1 items-center justify-center gap-2 rounded-md border px-3 py-2 text-sm font-medium transition ${value === m ? 'border-blue-600 bg-blue-50 text-blue-800 ring-2 ring-blue-600 dark:bg-blue-950 dark:text-blue-200' : 'hover:border-blue-400'}`}
        >
            <Icon className="h-4 w-4" />
            {label}
        </button>
    );

    return (
        <div role="radiogroup" aria-label={t('Payment Method')} className="flex gap-2">
            {option('card', t('Card'), CreditCard)}
            {option('bank', t('Bank account (ACH)'), Landmark)}
        </div>
    );
}

/** Routing and account number for an Authorize.Net eCheck. */
export function EcheckFields({ value, onChange, errors = {} }: { value: EcheckAccount; onChange: (v: EcheckAccount) => void; errors?: Record<string, string> }) {
    const { t } = useTranslation();
    const set = (k: keyof EcheckAccount, v: string) => onChange({ ...value, [k]: v });
    const digits = (s: string) => s.replace(/\D/g, '');
    const err = (k: string) => errors[k] && <p className="text-sm text-red-600">{errors[k]}</p>;

    return (
        <div className="grid gap-3 sm:grid-cols-2">
            <div className="space-y-1 sm:col-span-2">
                <Label htmlFor="account_name">{t('Name on the account')}</Label>
                <Input id="account_name" autoComplete="name" value={value.account_name} onChange={(e) => set('account_name', e.target.value)} required />
                {err('account_name')}
            </div>
            <div className="space-y-1">
                <Label htmlFor="routing_number">{t('Routing number')}</Label>
                <Input id="routing_number" inputMode="numeric" maxLength={9} autoComplete="off" value={value.routing_number} onChange={(e) => set('routing_number', digits(e.target.value))} required />
                {err('routing_number')}
            </div>
            <div className="space-y-1">
                <Label htmlFor="account_number">{t('Account number')}</Label>
                <Input id="account_number" inputMode="numeric" maxLength={17} autoComplete="off" value={value.account_number} onChange={(e) => set('account_number', digits(e.target.value))} required />
                {err('account_number')}
            </div>
            <div className="space-y-1 sm:col-span-2">
                <Label htmlFor="account_type">{t('Account type')}</Label>
                <select
                    id="account_type"
                    value={value.account_type}
                    onChange={(e) => set('account_type', e.target.value)}
                    className="h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs"
                >
                    <option value="checking">{t('Personal checking')}</option>
                    <option value="savings">{t('Personal savings')}</option>
                    <option value="businessChecking">{t('Business checking')}</option>
                </select>
                {err('account_type')}
            </div>
        </div>
    );
}

/** The debit authorization (NACHA mandate) the payer must accept. */
export function BankMandate({ checked, onChange, payee, error }: { checked: boolean; onChange: (v: boolean) => void; payee: string; error?: string }) {
    const { t } = useTranslation();

    return (
        <div className="space-y-1">
            <label className="flex items-start gap-2 text-sm">
                <input type="checkbox" className="mt-1" checked={checked} onChange={(e) => onChange(e.target.checked)} required />
                <span>
                    {t('I authorize :payee to debit the bank account above, once, for the amount shown. Bank payments take 3 to 5 business days to clear. I can cancel this authorization by contacting :payee before it clears.', { payee })}
                </span>
            </label>
            {error && <p className="text-sm text-red-600">{error}</p>}
        </div>
    );
}

export type StripeBankResult = { payment_intent_id: string } | { error: string } | { cancelled: true };

/**
 * Stripe ACH: ask the server (intentUrl) for a PaymentIntent, let the payer link their bank in Stripe's window,
 * and confirm. The server re-checks the intent before recording anything, so nothing here is trusted.
 */
export async function payByStripeBank(
    stripe: Stripe | null,
    intentUrl: string,
    amount: number,
    billing: { name: string; email: string },
): Promise<StripeBankResult> {
    if (!stripe) return { error: 'The payment form has not loaded yet.' };

    let clientSecret: string;
    try {
        const { data } = await axios.post(intentUrl, { amount });
        clientSecret = data.client_secret;
    } catch (e: unknown) {
        const response = (e as { response?: { data?: { message?: string } } }).response;
        return { error: response?.data?.message ?? 'Bank payments are not available right now.' };
    }

    const collected = await stripe.collectBankAccountForPayment({
        clientSecret,
        params: { payment_method_type: 'us_bank_account', payment_method_data: { billing_details: billing } },
    });
    if (collected.error) return { error: collected.error.message ?? 'Could not link the bank account.' };
    // The payer closed Stripe's window without choosing an account.
    if (collected.paymentIntent.status === 'requires_payment_method') return { cancelled: true };

    const confirmed = await stripe.confirmUsBankAccountPayment(clientSecret);
    if (confirmed.error) return { error: confirmed.error.message ?? 'The bank payment could not be confirmed.' };

    return { payment_intent_id: confirmed.paymentIntent.id };
}
