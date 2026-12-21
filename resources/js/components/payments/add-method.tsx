import axios from 'axios';
import { FormEvent, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { loadStripe, Stripe } from '@stripe/stripe-js';
import { CardElement, Elements, useElements, useStripe } from '@stripe/react-stripe-js';
import { EcheckAccount, EcheckFields, emptyEcheckAccount, PayMethod, PayMethodToggle } from '@/components/payments/bank-account';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';

/**
 * Saves a card or bank account for later payments. Stripe: Stripe.js sends the details straight to Stripe and
 * this page passes back only a SetupIntent id. Authorize.Net: the details are typed here and sent once to the
 * server, which hands them to Authorize.Net and keeps the last four digits. See Payments/Vault/README.md.
 */

interface Billing {
    name: string;
    email: string | null;
}

interface FormProps {
    type: PayMethod;
    billing: Billing;
    onSaved: () => void;
}

const URL = '/member/payment-methods';

/** The member's permission to debit a saved bank account more than once. */
function SaveBankMandate({ checked, onChange }: { checked: boolean; onChange: (v: boolean) => void }) {
    const { t } = useTranslation();
    const { organization } = usePage().props as unknown as { organization?: { name: string } };
    const payee = organization?.name || t('the synagogue');

    return (
        <label className="flex items-start gap-2 text-sm">
            <input type="checkbox" className="mt-1" checked={checked} onChange={(e) => onChange(e.target.checked)} required />
            <span>
                {t('I authorize :payee to save this bank account and debit it for payments I make here, and for autopay if I turn it on. I can end this authorization by removing the account.', { payee })}
            </span>
        </label>
    );
}

function StripeForm({ type, billing, onSaved }: FormProps) {
    const { t } = useTranslation();
    const stripe = useStripe();
    const elements = useElements();
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [authorized, setAuthorized] = useState(false);
    const billing_details = { name: billing.name, email: billing.email ?? undefined };

    /** The confirmed SetupIntent's id, or null when the member closed the bank window. Throws a message to show. */
    const confirm = async (clientSecret: string): Promise<string | null> => {
        if (!stripe) throw new Error(t('The payment form has not loaded yet.'));

        if (type === 'card') {
            const card = elements?.getElement(CardElement);
            if (!card) throw new Error(t('The payment form has not loaded yet.'));
            const { error, setupIntent } = await stripe.confirmCardSetup(clientSecret, { payment_method: { card, billing_details } });
            if (error) throw new Error(error.message);
            return setupIntent.id;
        }

        const linked = await stripe.collectBankAccountForSetup({
            clientSecret,
            params: { payment_method_type: 'us_bank_account', payment_method_data: { billing_details } },
        });
        if (linked.error) throw new Error(linked.error.message);
        if (linked.setupIntent.status === 'requires_payment_method') return null;

        const { error, setupIntent } = await stripe.confirmUsBankAccountSetup(clientSecret);
        if (error) throw new Error(error.message);
        return setupIntent.id;
    };

    const submit = async (e: FormEvent) => {
        e.preventDefault();
        setError(null);
        setBusy(true);
        try {
            const { data } = await axios.post('/member/payment/setup-intent', { type });
            const setup_intent_id = await confirm(data.client_secret);
            if (!setup_intent_id) return setBusy(false);
            router.post(URL, { setup_intent_id }, { preserveScroll: true, onSuccess: onSaved, onFinish: () => setBusy(false) });
        } catch (e: unknown) {
            const fromServer = (e as { response?: { data?: { message?: string } } }).response?.data?.message;
            setError(fromServer || (e as Error).message || t('The payment method was not saved. Please try again.'));
            setBusy(false);
        }
    };

    return (
        <form onSubmit={submit} className="space-y-4">
            {error && <p role="alert" className="text-sm text-red-600">{error}</p>}
            {type === 'card' ? (
                <div className="rounded-md border bg-white px-3 py-3">
                    <CardElement options={{ style: { base: { fontSize: '16px', color: '#111827' } } }} />
                </div>
            ) : (
                <>
                    <p className="text-sm text-muted-foreground">{t('Stripe will open a window where you sign in to your bank to link the account.')}</p>
                    <SaveBankMandate checked={authorized} onChange={setAuthorized} />
                </>
            )}
            <Button type="submit" disabled={!stripe || busy || (type === 'bank' && !authorized)}>
                {busy ? t('Saving...') : type === 'card' ? t('Save card') : t('Link bank account')}
            </Button>
        </form>
    );
}

function AuthorizeNetForm({ type, billing, onSaved }: FormProps) {
    const { t } = useTranslation();
    const errors = (usePage().props.errors ?? {}) as Record<string, string>;
    const [card, setCard] = useState({ card_number: '', expiration_date: '', cvv: '' });
    const [account, setAccount] = useState<EcheckAccount>({ ...emptyEcheckAccount, account_name: billing.name });
    const [authorized, setAuthorized] = useState(false);
    const [busy, setBusy] = useState(false);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        router.post(URL, type === 'card' ? { type, ...card } : { type, ...account, authorized }, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onSuccess: (page) => {
                if (!(page.props.flash as { error?: string } | undefined)?.error) onSaved();
            },
            onFinish: () => setBusy(false),
        });
    };

    const field = (key: keyof typeof card, label: string, placeholder: string, autoComplete: string) => (
        <div className="space-y-1">
            <Label htmlFor={key}>{label}</Label>
            <Input
                id={key}
                inputMode="numeric"
                autoComplete={autoComplete}
                placeholder={placeholder}
                value={card[key]}
                onChange={(e) => setCard({ ...card, [key]: e.target.value })}
                required
            />
            {errors[key] && <p className="text-sm text-red-600">{errors[key]}</p>}
        </div>
    );

    return (
        <form onSubmit={submit} className="space-y-4">
            {type === 'card' ? (
                <div className="grid gap-3 sm:grid-cols-3">
                    {field('card_number', t('Card Number'), '1234 5678 9012 3456', 'cc-number')}
                    {field('expiration_date', t('Expiration (MM/YY)'), '12/28', 'cc-exp')}
                    {field('cvv', t('CVV'), '123', 'cc-csc')}
                </div>
            ) : (
                <>
                    <EcheckFields value={account} onChange={setAccount} errors={errors} />
                    <SaveBankMandate checked={authorized} onChange={setAuthorized} />
                </>
            )}
            <Button type="submit" disabled={busy || (type === 'bank' && !authorized)}>
                {busy ? t('Saving...') : type === 'card' ? t('Save card') : t('Save bank account')}
            </Button>
        </form>
    );
}

export function AddMethod({ processor, stripePublicKey, bankEnabled, billing, onSaved }: {
    processor: string;
    stripePublicKey: string | null;
    bankEnabled: boolean;
    billing: Billing;
    onSaved: () => void;
}) {
    const [type, setType] = useState<PayMethod>('card');
    const [stripe] = useState<Promise<Stripe | null> | null>(() => (processor === 'stripe' && stripePublicKey ? loadStripe(stripePublicKey) : null));
    const form = { type, billing, onSaved };

    return (
        <div className="space-y-4">
            {bankEnabled && <PayMethodToggle value={type} onChange={setType} />}
            {stripe ? (
                <Elements stripe={stripe}>
                    <StripeForm key={type} {...form} />
                </Elements>
            ) : (
                processor === 'authorize_net' && <AuthorizeNetForm key={type} {...form} />
            )}
        </div>
    );
}
