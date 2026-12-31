import { useTranslation } from '@/hooks/use-translation';
import { router } from '@inertiajs/react';
import axios from 'axios';
import { useEffect, useRef, useState } from 'react';

/**
 * Pay an invoice with PayPal. The server creates the order and captures it; the browser only gets the member's
 * approval in between, so nothing is charged here. See app/Services/Payments/PayPal/README.md.
 */

export interface PayPalConfig {
    clientId: string;
    currency: string;
}

interface PayPalButtons {
    render: (container: HTMLElement) => Promise<void>;
    close: () => Promise<void>;
}

interface PayPalSdk {
    Buttons: (options: {
        onClick: (data: unknown, actions: { resolve: () => unknown; reject: () => unknown }) => unknown;
        createOrder: () => Promise<string>;
        onApprove: (data: { orderID: string }) => Promise<void>;
        onError: (error: unknown) => void;
    }) => PayPalButtons;
}

const sdks = new Map<string, Promise<PayPalSdk>>();

/** PayPal's script, loaded once per page load. A failed load is forgotten, so coming back tries again. */
function loadPayPal({ clientId, currency }: PayPalConfig): Promise<PayPalSdk> {
    const src = `https://www.paypal.com/sdk/js?${new URLSearchParams({ 'client-id': clientId, currency, intent: 'capture' })}`;
    const loading =
        sdks.get(src) ??
        new Promise<PayPalSdk>((resolve, reject) => {
            const script = document.createElement('script');
            const fail = () => {
                sdks.delete(src);
                script.remove();
                reject(new Error('PayPal did not load.'));
            };
            script.src = src;
            script.async = true;
            script.onload = () => {
                const sdk = (window as unknown as { paypal?: PayPalSdk }).paypal;
                if (sdk) resolve(sdk);
                else fail();
            };
            script.onerror = fail;
            document.body.appendChild(script);
        });
    sdks.set(src, loading);

    return loading;
}

export function PayPalPaymentForm({ invoice, config }: { invoice: { id: number; balance: number }; config: PayPalConfig }) {
    const { t } = useTranslation();
    const { clientId, currency } = config;
    const [amount, setAmount] = useState(invoice.balance.toFixed(2));
    const [error, setError] = useState<string | null>(null);
    const [processing, setProcessing] = useState(false);
    const container = useRef<HTMLDivElement>(null);
    // PayPal keeps the callbacks it was given at first, so they read the current values from here.
    const current = useRef({ amount, invoice, t });

    useEffect(() => {
        current.current = { amount, invoice, t };
    });

    useEffect(() => {
        let buttons: PayPalButtons | null = null;
        let left = false;
        let ordered = 0;
        let failure: string | null = null;

        loadPayPal({ clientId, currency })
            .then((paypal) => {
                if (left || !container.current) return;
                buttons = paypal.Buttons({
                    onClick: (_data, actions) => {
                        const { amount, invoice, t } = current.current;
                        const value = Number(amount);
                        failure = null;
                        if (value >= 0.01 && value <= invoice.balance) {
                            setError(null);
                            return actions.resolve();
                        }
                        setError(t('Please enter a valid amount up to :max', { max: `$${invoice.balance.toFixed(2)}` }));
                        return actions.reject();
                    },
                    createOrder: async () => {
                        const { amount, invoice } = current.current;
                        ordered = Number(amount);
                        try {
                            const { data } = await axios.post<{ id: string }>(`/member/invoices/${invoice.id}/pay/paypal-order`, { amount: ordered });
                            return data.id;
                        } catch (e) {
                            failure = (axios.isAxiosError(e) && e.response?.data?.message) || null;
                            throw e;
                        }
                    },
                    onApprove: ({ orderID }) =>
                        new Promise<void>((resolve) => {
                            setProcessing(true);
                            router.post(
                                `/member/invoices/${current.current.invoice.id}/pay`,
                                { order_id: orderID, amount: ordered },
                                {
                                    preserveState: true,
                                    onError: (errors) => setError(Object.values(errors)[0]),
                                    onFinish: () => {
                                        setProcessing(false);
                                        resolve();
                                    },
                                },
                            );
                        }),
                    onError: () => setError(failure ?? current.current.t('PayPal could not start the payment. You were not charged. Please try again.')),
                });
                return buttons.render(container.current);
            })
            .catch(() => {
                if (!left) setError(current.current.t('PayPal did not load. Turn off any ad blocker for this page and reload it.'));
            });

        return () => {
            left = true;
            buttons?.close().catch(() => {});
        };
    }, [clientId, currency]);

    return (
        <div className="space-y-6">
            {error && (
                <div role="alert" className="rounded border border-red-400 bg-red-100 px-4 py-3 text-red-700">
                    {error}
                </div>
            )}

            <div>
                <label htmlFor="paypal_amount" className="mb-2 block text-sm font-medium text-gray-700">
                    {t('Payment Amount')}
                </label>
                <div className="relative">
                    <span className="absolute start-3 top-2.5 text-gray-500">$</span>
                    <input
                        id="paypal_amount"
                        type="number"
                        step="0.01"
                        min="0.01"
                        max={invoice.balance.toFixed(2)}
                        value={amount}
                        onChange={(e) => setAmount(e.target.value)}
                        disabled={processing}
                        className="w-full rounded-md border border-gray-300 py-2 ps-8 pe-3"
                    />
                </div>
            </div>

            <div className="text-center">
                <p className="mb-4 text-gray-600" aria-live="polite">
                    {processing ? t('Processing...') : t('Click the PayPal button below to complete your payment')}
                </p>
                <div ref={container} className={processing ? 'pointer-events-none opacity-50' : ''} />
            </div>
        </div>
    );
}
