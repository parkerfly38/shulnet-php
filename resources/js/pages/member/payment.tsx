import { useTranslation } from '@/hooks/use-translation';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { FormEvent, useEffect, useState } from 'react';
import { loadStripe, Stripe, StripeElements } from '@stripe/stripe-js';
import { Elements, CardElement, useStripe, useElements } from '@stripe/react-stripe-js';
import { SavedMethod, SavedMethodPicker } from '@/components/payments/saved-method';
import { BankMandate, EcheckAccount, EcheckFields, emptyEcheckAccount, PayMethod, PayMethodToggle, payByStripeBank } from '@/components/payments/bank-account';

interface Invoice {
    id: number;
    invoice_number: string;
    invoice_date: string;
    due_date: string;
    status: string;
    total: number;
    amount_paid: number;
    balance: number;
    pending_amount?: number;
}

interface Member {
    id: number;
    first_name: string;
    last_name: string;
    email: string;
}

interface Props {
    invoice: Invoice;
    member: Member;
    processor: string;
    stripePublicKey?: string;
    achEnabled?: boolean;
    savedMethods?: SavedMethod[];
}

function StripePaymentForm({ invoice, member }: { invoice: Invoice; member: Member }) {
    const { t } = useTranslation();
    const stripe = useStripe();
    const elements = useElements();
    const [error, setError] = useState<string | null>(null);
    const [processing, setProcessing] = useState(false);
    const [amount, setAmount] = useState<string>(invoice.balance.toFixed(2));

    const handleSubmit = async (event: FormEvent) => {
        event.preventDefault();

        if (!stripe || !elements) {
            return;
        }

        const paymentAmount = parseFloat(amount);
        if (isNaN(paymentAmount) || paymentAmount <= 0 || paymentAmount > invoice.balance) {
            setError(`Please enter a valid amount between $0.01 and $${invoice.balance.toFixed(2)}`);
            return;
        }

        setProcessing(true);
        setError(null);

        const cardElement = elements.getElement(CardElement);

        if (!cardElement) {
            setError('Card element not found');
            setProcessing(false);
            return;
        }

        try {
            const { error: methodError, paymentMethod } = await stripe.createPaymentMethod({
                type: 'card',
                card: cardElement,
                billing_details: {
                    name: `${member.first_name} ${member.last_name}`,
                    email: member.email,
                },
            });

            if (methodError) {
                setError(methodError.message || 'Payment method creation failed');
                setProcessing(false);
                return;
            }

            // Submit to backend
            router.post(`/member/invoices/${invoice.id}/pay`, {
                payment_method_id: paymentMethod?.id,
                amount: paymentAmount,
            }, {
                onError: (errors) => {
                    setError(Object.values(errors)[0] as string);
                    setProcessing(false);
                },
            });
        } catch (err: any) {
            setError(err.message || 'An unexpected error occurred');
            setProcessing(false);
        }
    };

    return (
        <form onSubmit={handleSubmit} className="space-y-6">
            {error && (
                <div className="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded">
                    {error}
                </div>
            )}

            <div>
                <label className="block text-sm font-medium text-gray-700 mb-2">
                    {t('Payment Amount')}
                </label>
                <div className="relative">
                    <span className="absolute start-3 top-2.5 text-gray-500">$</span>
                    <input
                        type="number"
                        step="0.01"
                        min="0.01"
                        max={invoice.balance}
                        value={amount}
                        onChange={(e) => setAmount(e.target.value)}
                        className="w-full border border-gray-300 rounded-md ps-8 pe-3 py-2"
                    />
                </div>
                <p className="text-sm text-gray-500 mt-1">
                    Maximum: ${invoice.balance.toFixed(2)}
                </p>
            </div>

            <div>
                <label className="block text-sm font-medium text-gray-700 mb-2">
                    {t('Card Information')}
                </label>
                <div className="border border-gray-300 rounded-md p-3">
                    <CardElement
                        options={{
                            style: {
                                base: {
                                    fontSize: '16px',
                                    color: '#424770',
                                    '::placeholder': {
                                        color: '#aab7c4',
                                    },
                                },
                                invalid: {
                                    color: '#9e2146',
                                },
                            },
                        }}
                    />
                </div>
            </div>

            <button
                type="submit"
                disabled={!stripe || processing}
                className="w-full bg-green-600 hover:bg-green-700 disabled:bg-gray-400 text-white font-semibold py-3 px-4 rounded-md transition-colors"
            >
                {processing ? 'Processing...' : `Pay $${parseFloat(amount || '0').toFixed(2)}`}
            </button>
        </form>
    );
}

function AuthorizeNetPaymentForm({ invoice }: { invoice: Invoice }) {
    const { t } = useTranslation();
    const { data, setData, post, processing, errors } = useForm({
        card_number: '',
        expiration_date: '',
        cvv: '',
        amount: invoice.balance.toFixed(2),
    });

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        const paymentAmount = parseFloat(data.amount);
        if (isNaN(paymentAmount) || paymentAmount <= 0 || paymentAmount > invoice.balance) {
            return;
        }
        post(`/member/invoices/${invoice.id}/pay`);
    };

    return (
        <form onSubmit={handleSubmit} className="space-y-6">
            {errors && Object.values(errors).length > 0 && (
                <div className="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded">
                    {Object.values(errors)[0]}
                </div>
            )}

            <div>
                <label className="block text-sm font-medium text-gray-700 mb-2">
                    {t('Payment Amount')}
                </label>
                <div className="relative">
                    <span className="absolute start-3 top-2.5 text-gray-500">$</span>
                    <input
                        type="number"
                        step="0.01"
                        min="0.01"
                        max={invoice.balance}
                        value={data.amount}
                        onChange={(e) => setData('amount', e.target.value)}
                        className="w-full border border-gray-300 rounded-md ps-8 pe-3 py-2"
                        required
                    />
                </div>
                <p className="text-sm text-gray-500 mt-1">
                    Maximum: ${invoice.balance.toFixed(2)}
                </p>
            </div>

            <div>
                <label className="block text-sm font-medium text-gray-700 mb-2">
                    {t('Card Number')}
                </label>
                <input
                    type="text"
                    value={data.card_number}
                    onChange={(e) => setData('card_number', e.target.value)}
                    placeholder="1234 5678 9012 3456"
                    className="w-full border border-gray-300 rounded-md px-3 py-2"
                    required
                />
            </div>

            <div className="grid grid-cols-2 gap-4">
                <div>
                    <label className="block text-sm font-medium text-gray-700 mb-2">
                        Expiration (MMYY)
                    </label>
                    <input
                        type="text"
                        value={data.expiration_date}
                        onChange={(e) => setData('expiration_date', e.target.value)}
                        placeholder="1225"
                        className="w-full border border-gray-300 rounded-md px-3 py-2"
                        required
                    />
                </div>
                <div>
                    <label className="block text-sm font-medium text-gray-700 mb-2">
                        {t('CVV')}
                    </label>
                    <input
                        type="text"
                        value={data.cvv}
                        onChange={(e) => setData('cvv', e.target.value)}
                        placeholder="123"
                        className="w-full border border-gray-300 rounded-md px-3 py-2"
                        required
                    />
                </div>
            </div>

            <button
                type="submit"
                disabled={processing}
                className="w-full bg-green-600 hover:bg-green-700 disabled:bg-gray-400 text-white font-semibold py-3 px-4 rounded-md transition-colors"
            >
                {processing ? 'Processing...' : `Pay $${parseFloat(data.amount || '0').toFixed(2)}`}
            </button>
        </form>
    );
}

/** Pay from a bank account: Stripe links it in its own window; Authorize.Net takes the routing and account number. */
function BankPaymentForm({ invoice, member, processor, stripe }: { invoice: Invoice; member: Member; processor: string; stripe: Stripe | null }) {
    const { t } = useTranslation();
    const { organization, errors: pageErrors } = usePage().props as unknown as { organization?: { name: string }; errors?: Record<string, string> };
    const errors = pageErrors ?? {};
    const [amount, setAmount] = useState<string>(invoice.balance.toFixed(2));
    const [account, setAccount] = useState<EcheckAccount>({ ...emptyEcheckAccount, account_name: `${member.first_name} ${member.last_name}`.trim() });
    const [authorized, setAuthorized] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [processing, setProcessing] = useState(false);

    const handleSubmit = async (event: FormEvent) => {
        event.preventDefault();
        const paymentAmount = parseFloat(amount);
        if (isNaN(paymentAmount) || paymentAmount <= 0 || paymentAmount > invoice.balance) {
            setError(t('Please enter a valid amount up to :max', { max: `$${invoice.balance.toFixed(2)}` }));
            return;
        }

        setError(null);
        setProcessing(true);
        let fields: Record<string, string | number | boolean> = {};

        if (processor === 'stripe') {
            const result = await payByStripeBank(stripe, `/member/invoices/${invoice.id}/pay/bank-intent`, paymentAmount, {
                name: `${member.first_name} ${member.last_name}`.trim(),
                email: member.email,
            });
            if ('cancelled' in result) {
                setProcessing(false);
                return;
            }
            if ('error' in result) {
                setError(t(result.error));
                setProcessing(false);
                return;
            }
            fields = { payment_intent_id: result.payment_intent_id };
        } else {
            fields = { ...account, authorized };
        }

        router.post(
            `/member/invoices/${invoice.id}/pay`,
            { method: 'bank', amount: paymentAmount, ...fields },
            { onFinish: () => setProcessing(false) },
        );
    };

    return (
        <form onSubmit={handleSubmit} className="space-y-6">
            {error && <div className="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded">{error}</div>}

            <div>
                <label className="block text-sm font-medium text-gray-700 mb-2">{t('Payment Amount')}</label>
                <div className="relative">
                    <span className="absolute start-3 top-2.5 text-gray-500">$</span>
                    <input
                        type="number"
                        step="0.01"
                        min="0.01"
                        max={invoice.balance}
                        value={amount}
                        onChange={(e) => setAmount(e.target.value)}
                        className="w-full border border-gray-300 rounded-md ps-8 pe-3 py-2"
                    />
                </div>
                {errors.amount && <p className="text-sm text-red-600 mt-1">{errors.amount}</p>}
            </div>

            {processor === 'stripe' ? (
                <p className="text-sm text-gray-600">
                    {t('Stripe will open a window to link your bank: sign in to your bank, or enter your routing and account numbers and confirm two small deposits.')}
                </p>
            ) : (
                <EcheckFields value={account} onChange={setAccount} errors={errors} />
            )}

            <BankMandate checked={authorized} onChange={setAuthorized} payee={organization?.name || t('the synagogue')} error={errors.authorized} />

            <button
                type="submit"
                disabled={processing || !authorized}
                className="w-full bg-green-600 hover:bg-green-700 disabled:bg-gray-400 text-white font-semibold py-3 px-4 rounded-md transition-colors"
            >
                {processing ? t('Processing...') : t('Pay :amount from my bank', { amount: `$${parseFloat(amount || '0').toFixed(2)}` })}
            </button>
            <p className="text-xs text-gray-500">{t('Bank payments take 3 to 5 business days to clear. The invoice shows Pending until then.')}</p>
        </form>
    );
}

/** Pay with a saved method: only its id is sent, and the server charges the token kept by the processor. */
function SavedMethodPaymentForm({ invoice, methodId }: { invoice: Invoice; methodId: number }) {
    const { t } = useTranslation();
    const { data, setData, transform, post, processing, errors } = useForm({ amount: invoice.balance.toFixed(2) });
    const amount = parseFloat(data.amount || '0');

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        transform((form) => ({ ...form, saved_payment_method_id: methodId }));
        post(`/member/invoices/${invoice.id}/pay`);
    };

    return (
        <form onSubmit={handleSubmit} className="space-y-6">
            <div>
                <label htmlFor="saved_amount" className="mb-2 block text-sm font-medium text-gray-700">
                    {t('Payment Amount')}
                </label>
                <div className="relative">
                    <span className="absolute start-3 top-2.5 text-gray-500">$</span>
                    <input
                        id="saved_amount"
                        type="number"
                        step="0.01"
                        min="0.01"
                        max={invoice.balance.toFixed(2)}
                        value={data.amount}
                        onChange={(e) => setData('amount', e.target.value)}
                        className="w-full rounded-md border border-gray-300 py-2 ps-8 pe-3"
                        required
                    />
                </div>
                {errors.amount && <p className="mt-1 text-sm text-red-600">{errors.amount}</p>}
            </div>
            <button
                type="submit"
                disabled={processing}
                className="w-full rounded-md bg-green-600 px-4 py-3 font-semibold text-white transition-colors hover:bg-green-700 disabled:bg-gray-400"
            >
                {processing ? t('Processing...') : t('Pay :amount', { amount: `$${amount.toFixed(2)}` })}
            </button>
        </form>
    );
}

function StripeBankPaymentForm(props: { invoice: Invoice; member: Member }) {
    const stripe = useStripe();

    return <BankPaymentForm {...props} processor="stripe" stripe={stripe} />;
}

function PayPalPaymentForm({ invoice }: { invoice: Invoice }) {
    const { t } = useTranslation();
    const [error, setError] = useState<string | null>(null);
    const [loading, setLoading] = useState(false);

    useEffect(() => {
        // Load PayPal SDK
        const script = document.createElement('script');
        script.src = `https://www.paypal.com/sdk/js?client-id=${(window as any).paypalClientId || ''}&currency=USD`;
        script.async = true;
        script.onload = () => {
            if ((window as any).paypal) {
                (window as any).paypal.Buttons({
                    createOrder: (data: any, actions: any) => {
                        setLoading(true);
                        return actions.order.create({
                            purchase_units: [{
                                amount: {
                                    value: invoice.total.toFixed(2),
                                },
                            }],
                        });
                    },
                    onApprove: (data: any, actions: any) => {
                        return actions.order.capture().then(() => {
                            router.post(`/member/invoices/${invoice.id}/pay`, {
                                order_id: data.orderID,
                            });
                        });
                    },
                    onError: (err: any) => {
                        setError('PayPal payment failed');
                        setLoading(false);
                    },
                }).render('#paypal-button-container');
            }
        };
        document.body.appendChild(script);

        return () => {
            document.body.removeChild(script);
        };
    }, [invoice]);

    return (
        <div className="space-y-6">
            {error && (
                <div className="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded">
                    {error}
                </div>
            )}

            <div className="text-center">
                <p className="text-gray-600 mb-4">
                    {t('Click the PayPal button below to complete your payment')}
                </p>
                <div id="paypal-button-container"></div>
            </div>
        </div>
    );
}

export default function PaymentPage({ invoice, member, processor, stripePublicKey, achEnabled = false, savedMethods = [] }: Props) {
    const { t } = useTranslation();
    const [method, setMethod] = useState<PayMethod>('card');
    const bank = achEnabled && method === 'bank';
    // null means paying with a card or bank account that isn't saved.
    const [savedId, setSavedId] = useState<number | null>(savedMethods[0]?.id ?? null);
    const formatCurrency = (amount: number) => {
        return new Intl.NumberFormat('en-US', {
            style: 'currency',
            currency: 'USD',
        }).format(amount);
    };

    const formatDate = (dateString: string) => {
        // Invoice dates are calendar days sent as midnight UTC; local time would show the day before.
        return new Date(dateString).toLocaleDateString('en-US', {
            year: 'numeric',
            month: 'long',
            day: 'numeric',
            timeZone: 'UTC',
        });
    };

    // Initialize Stripe promise once
    const [stripePromise] = useState<Promise<Stripe | null> | null>(() => {
        if (processor === 'stripe' && stripePublicKey) {
            return loadStripe(stripePublicKey);
        }
        return null;
    });

    return (
        <AppLayout>
            <Head title={`Pay Invoice ${invoice.invoice_number}`} />

            <div className="py-12">
                <div className="max-w-2xl mx-auto sm:px-6 lg:px-8">
                    <div className="mb-6">
                        <Link
                            href={`/member/invoices/${invoice.id}`}
                            className="text-blue-600 hover:text-blue-800 flex items-center"
                        >
                            <svg className="w-5 h-5 me-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M15 19l-7-7 7-7" />
                            </svg>
                            {t('Back to Invoice')}
                        </Link>
                    </div>

                    <div className="bg-white text-gray-900 overflow-hidden shadow-sm sm:rounded-lg p-8">
                        <h1 className="text-2xl font-bold text-gray-900 mb-6">{t('Pay Invoice')}</h1>

                        {/* Invoice Summary */}
                        <div className="bg-gray-50 rounded-lg p-4 mb-8">
                            <div className="flex justify-between items-center mb-2">
                                <span className="text-gray-600">{t('Invoice Number:')}</span>
                                <span className="font-semibold">#{invoice.invoice_number}</span>
                            </div>
                            <div className="flex justify-between items-center mb-2">
                                <span className="text-gray-600">{t('Due Date:')}</span>
                                <span className="font-semibold">{formatDate(invoice.due_date)}</span>
                            </div>
                            <div className="flex justify-between items-center mb-2">
                                <span className="text-gray-600">{t('Total Amount:')}</span>
                                <span className="font-semibold">{formatCurrency(invoice.total)}</span>
                            </div>
                            {invoice.amount_paid > 0 && (
                                <div className="flex justify-between items-center mb-2">
                                    <span className="text-gray-600">{t('Amount Paid:')}</span>
                                    <span className="font-semibold text-green-600">{formatCurrency(invoice.amount_paid)}</span>
                                </div>
                            )}
                            {(invoice.pending_amount ?? 0) > 0 && (
                                <div className="flex justify-between items-center mb-2">
                                    <span className="text-gray-600">{t('Bank payment clearing:')}</span>
                                    <span className="font-semibold text-yellow-700">{formatCurrency(invoice.pending_amount ?? 0)}</span>
                                </div>
                            )}
                            <div className="flex justify-between items-center pt-2 border-t border-gray-200">
                                <span className="text-lg font-bold text-gray-900">{t('Balance Due:')}</span>
                                <span className="text-lg font-bold text-gray-900">{formatCurrency(invoice.balance)}</span>
                            </div>
                        </div>

                        {/* Payment Form */}
                        <div>
                            <h2 className="text-lg font-semibold text-gray-900 mb-4">{t('Payment Method')}</h2>
                            
                            {savedMethods.length > 0 && (
                                <div className="mb-6">
                                    <SavedMethodPicker methods={savedMethods} value={savedId} onChange={setSavedId} />
                                </div>
                            )}
                            {savedId !== null && <SavedMethodPaymentForm invoice={invoice} methodId={savedId} />}

                            {savedId === null && achEnabled && (
                                <div className="mb-6">
                                    <PayMethodToggle value={method} onChange={setMethod} />
                                </div>
                            )}

                            {savedId === null && processor === 'stripe' && stripePromise && (
                                <Elements stripe={stripePromise}>
                                    {bank ? <StripeBankPaymentForm invoice={invoice} member={member} /> : <StripePaymentForm invoice={invoice} member={member} />}
                                </Elements>
                            )}

                            {savedId === null && processor === 'authorize_net' && (
                                bank ? <BankPaymentForm invoice={invoice} member={member} processor="authorize_net" stripe={null} /> : <AuthorizeNetPaymentForm invoice={invoice} />
                            )}

                            {processor === 'paypal' && (
                                <PayPalPaymentForm invoice={invoice} />
                            )}
                            
                            {!processor && (
                                <div className="bg-yellow-50 border border-yellow-200 rounded-lg p-6">
                                    <div className="flex">
                                        <div className="flex-shrink-0">
                                            <svg className="h-5 w-5 text-yellow-400" viewBox="0 0 20 20" fill="currentColor">
                                                <path fillRule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clipRule="evenodd" />
                                            </svg>
                                        </div>
                                        <div className="ms-3">
                                            <h3 className="text-sm font-medium text-yellow-800">
                                                {t('Payment Processing Not Configured')}
                                            </h3>
                                            <div className="mt-2 text-sm text-yellow-700">
                                                <p>
                                                    {t('Online payment processing is not currently available. Please contact the office to arrange payment for this invoice.')}
                                                </p>
                                            </div>
                                            <div className="mt-4">
                                                <Link
                                                    href={`/member/invoices/${invoice.id}`}
                                                    className="text-sm font-medium text-yellow-800 hover:text-yellow-900"
                                                >
                                                    Return to Invoice →
                                                </Link>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            )}
                        </div>

                        <div className="mt-6 text-center text-sm text-gray-500">
                            <p>{t('Your payment information is secure and encrypted.')}</p>
                        </div>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
