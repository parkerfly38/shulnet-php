import { MutableRefObject, useEffect } from 'react';
import { CardElement, useElements, useStripe } from '@stripe/react-stripe-js';

/** Turns the card the visitor typed into a Stripe payment method id. */
export type Tokenizer = (billing: { name: string; email: string }) => Promise<{ payment_method_id?: string; error?: string }>;

/**
 * Stripe's card field for public pages (giving, guest event registration). Card details go straight to
 * Stripe; the page only receives a payment method id through tokenizerRef. Render inside <Elements>.
 */
export function StripeCard({ tokenizerRef }: { tokenizerRef: MutableRefObject<Tokenizer | null> }) {
    const stripe = useStripe();
    const elements = useElements();

    useEffect(() => {
        tokenizerRef.current = async (billing) => {
            const card = elements?.getElement(CardElement);
            if (!stripe || !card) return { error: 'The card form has not loaded yet.' };
            const { error, paymentMethod } = await stripe.createPaymentMethod({ type: 'card', card, billing_details: billing });
            return error ? { error: error.message ?? 'Card error' } : { payment_method_id: paymentMethod?.id };
        };
    }, [stripe, elements, tokenizerRef]);

    return (
        <div className="rounded-md border bg-white px-3 py-3">
            <CardElement options={{ style: { base: { fontSize: '16px', color: '#111827' } } }} />
        </div>
    );
}
