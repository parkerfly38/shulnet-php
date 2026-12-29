import { FormEvent, useRef, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { loadStripe, Stripe } from '@stripe/stripe-js';
import { Elements } from '@stripe/react-stripe-js';
import { CalendarPlus, CheckCircle2, Clock, Lock, MapPin, Repeat, Ticket, Video } from 'lucide-react';
import { useTranslation } from '@/hooks/use-translation';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { StripeCard, Tokenizer } from '@/components/payments/stripe-card';
import { useMoney } from '@/components/fundraising/shared';
import { PublicEvent, useEventFormat } from '@/components/calendar/format';

interface TicketOption {
    id: number;
    name: string;
    description: string | null;
    price: number;
    remaining: number | null;
}

interface Props {
    event: PublicEvent & {
        description: string | null;
        rsvp_message: string | null;
        online: boolean;
        calendar_name: string;
        repeats: boolean;
        ics: string;
    };
    registration: {
        required: boolean;
        open: boolean;
        closed_reason: string | null;
        guests_allowed: boolean;
        spots_remaining: number | null;
        tickets: TicketOption[];
        max_tickets: number;
    };
    payment: { enabled: boolean; processor: string; stripePublicKey: string | null };
    member: { first_name: string; last_name: string; email: string | null; phone: string | null } | null;
    thanks: { first_name: string; email: string; quantity: number; total: number } | null;
}

function RegistrationForm({ props, stripeReady }: { props: Props; stripeReady: boolean }) {
    const { event, registration, payment, member } = props;
    const { t } = useTranslation();
    const money = useMoney();
    const { errors: pageErrors } = usePage().props as unknown as { errors: Record<string, string> };
    const errors = pageErrors ?? {};
    const tokenizerRef = useRef<Tokenizer | null>(null);

    const [ticketId, setTicketId] = useState<number | null>(registration.tickets[0]?.id ?? null);
    const [quantity, setQuantity] = useState(1);
    const [person, setPerson] = useState({
        first_name: member?.first_name ?? '',
        last_name: member?.last_name ?? '',
        email: member?.email ?? '',
        phone: member?.phone ?? '',
        notes: '',
    });
    const [card, setCard] = useState({ card_number: '', expiration_date: '', cvv: '' });
    const [website, setWebsite] = useState('');
    const [processing, setProcessing] = useState(false);
    const [cardError, setCardError] = useState('');

    const ticket = registration.tickets.find((tk) => tk.id === ticketId) ?? null;
    const total = ticket ? ticket.price * quantity : 0;
    const needsPayment = total > 0;
    const maxQuantity = Math.max(1, Math.min(registration.max_tickets, ticket?.remaining ?? registration.max_tickets, registration.spots_remaining ?? registration.max_tickets));

    const set = (k: keyof typeof person, v: string) => setPerson({ ...person, [k]: v });
    const err = (k: string) => errors[k] && <p className="text-sm text-red-600">{errors[k]}</p>;

    const submit = async (e: FormEvent) => {
        e.preventDefault();
        setCardError('');
        setProcessing(true);
        let paymentFields: Record<string, string> = {};

        if (needsPayment) {
            if (payment.processor === 'stripe') {
                const result = await tokenizerRef.current?.({ name: `${person.first_name} ${person.last_name}`.trim(), email: person.email });
                if (!result || result.error) {
                    setCardError(result?.error ?? t('The card form has not loaded yet.'));
                    setProcessing(false);
                    return;
                }
                paymentFields = { payment_method_id: result.payment_method_id ?? '' };
            } else {
                paymentFields = card;
            }
        }

        router.post(
            `/calendar/events/${event.id}/register`,
            { ...person, ticket_type_id: ticketId, quantity, ...paymentFields, website },
            { preserveScroll: true, onFinish: () => setProcessing(false) },
        );
    };

    return (
        <form onSubmit={submit} className="space-y-5">
            {registration.tickets.length > 0 && (
                <div className="space-y-2">
                    <Label>{t('Ticket')}</Label>
                    <div className="space-y-2">
                        {registration.tickets.map((tk) => (
                            <label key={tk.id} className={`flex cursor-pointer items-start justify-between gap-3 rounded-lg border px-3 py-2 ${ticketId === tk.id ? 'border-blue-600 ring-2 ring-blue-600' : 'hover:border-blue-400'}`}>
                                <span className="flex items-start gap-2">
                                    <input type="radio" name="ticket" className="mt-1" checked={ticketId === tk.id} onChange={() => setTicketId(tk.id)} />
                                    <span>
                                        <span className="font-medium">{tk.name}</span>
                                        {tk.description && <span className="block text-xs text-muted-foreground">{tk.description}</span>}
                                        {tk.remaining !== null && <span className="block text-xs text-muted-foreground">{t(':count left', { count: tk.remaining })}</span>}
                                    </span>
                                </span>
                                <span className="font-semibold">{tk.price > 0 ? money(tk.price) : t('Free')}</span>
                            </label>
                        ))}
                    </div>
                    {err('ticket_type_id')}
                </div>
            )}

            <div className="flex items-center gap-3">
                <Label htmlFor="quantity">{registration.tickets.length > 0 ? t('Number of tickets') : t('Number of people')}</Label>
                <Input id="quantity" type="number" min={1} max={maxQuantity} value={quantity} onChange={(e) => setQuantity(Math.max(1, Math.min(maxQuantity, Number(e.target.value) || 1)))} className="w-24" />
            </div>
            {err('quantity')}

            <div className="grid gap-3 sm:grid-cols-2">
                <div className="space-y-1">
                    <Label htmlFor="first_name">{t('First name')}</Label>
                    <Input id="first_name" autoComplete="given-name" value={person.first_name} onChange={(e) => set('first_name', e.target.value)} required />
                    {err('first_name')}
                </div>
                <div className="space-y-1">
                    <Label htmlFor="last_name">{t('Last name')}</Label>
                    <Input id="last_name" autoComplete="family-name" value={person.last_name} onChange={(e) => set('last_name', e.target.value)} required />
                    {err('last_name')}
                </div>
                <div className="space-y-1">
                    <Label htmlFor="email">{t('Email')}</Label>
                    <Input id="email" type="email" autoComplete="email" value={person.email} onChange={(e) => set('email', e.target.value)} required />
                    {err('email')}
                </div>
                <div className="space-y-1">
                    <Label htmlFor="phone">{t('Phone (optional)')}</Label>
                    <Input id="phone" autoComplete="tel" value={person.phone} onChange={(e) => set('phone', e.target.value)} />
                </div>
                <div className="space-y-1 sm:col-span-2">
                    <Label htmlFor="notes">{t('Notes (optional)')}</Label>
                    <Textarea id="notes" rows={2} value={person.notes} onChange={(e) => set('notes', e.target.value)} placeholder={t('Dietary needs, accessibility, names of others in your group...')} />
                    {err('notes')}
                </div>
            </div>

            {/* Hidden from people; bots fill it in. */}
            <input type="text" name="website" value={website} onChange={(e) => setWebsite(e.target.value)} className="hidden" tabIndex={-1} autoComplete="off" aria-hidden="true" />

            {needsPayment && (
                <div className="space-y-2">
                    <Label>{t('Card')}</Label>
                    {payment.processor === 'stripe' && stripeReady && <StripeCard tokenizerRef={tokenizerRef} />}
                    {payment.processor === 'authorize_net' && (
                        <div className="grid grid-cols-[1fr_110px_90px] gap-2">
                            <Input placeholder={t('Card number')} inputMode="numeric" autoComplete="cc-number" value={card.card_number} onChange={(e) => setCard({ ...card, card_number: e.target.value })} aria-label={t('Card number')} />
                            <Input placeholder="MM/YY" autoComplete="cc-exp" value={card.expiration_date} onChange={(e) => setCard({ ...card, expiration_date: e.target.value })} aria-label={t('Expiration')} />
                            <Input placeholder="CVV" inputMode="numeric" autoComplete="cc-csc" value={card.cvv} onChange={(e) => setCard({ ...card, cvv: e.target.value })} aria-label="CVV" />
                        </div>
                    )}
                    {!payment.enabled && <p className="text-sm text-red-600">{t('Online payment is not available. Please contact the office to register.')}</p>}
                    {cardError && <p className="text-sm text-red-600">{cardError}</p>}
                    {(errors.card_number || errors.payment_method_id) && <p className="text-sm text-red-600">{errors.card_number ?? errors.payment_method_id}</p>}
                </div>
            )}

            <Button type="submit" size="lg" className="w-full" disabled={processing || (needsPayment && !payment.enabled)}>
                {processing ? t('Processing...') : needsPayment ? t('Register and pay :amount', { amount: money(total) }) : t('Register')}
            </Button>
            {needsPayment && <p className="text-center text-xs text-muted-foreground">{t('Your card details go straight to our payment processor.')}</p>}
        </form>
    );
}

export default function PublicEventPage(props: Props) {
    const { event, registration, payment, member, thanks } = props;
    const { t } = useTranslation();
    const money = useMoney();
    const fmt = useEventFormat();
    const { flash, organization } = usePage().props as unknown as { flash?: { error?: string | null }; organization?: { name: string } };
    const anyPaid = registration.tickets.some((tk) => tk.price > 0);
    const [stripePromise] = useState<Promise<Stripe | null> | null>(() =>
        anyPaid && payment.enabled && payment.processor === 'stripe' && payment.stripePublicKey ? loadStripe(payment.stripePublicKey) : null,
    );

    return (
        <div className="min-h-screen bg-gradient-to-b from-blue-50 to-white text-gray-900 dark:from-gray-950 dark:to-gray-900 dark:text-gray-100">
            <Head title={event.name} />
            <header className="mx-auto flex max-w-5xl items-center justify-between px-4 pt-8 text-sm font-medium text-blue-800 dark:text-blue-300">
                <span>{organization?.name}</span>
                <Link href="/calendar" className="hover:underline">
                    {t('Back to the calendar')}
                </Link>
            </header>
            <main className="mx-auto grid max-w-5xl gap-8 px-4 py-6 lg:grid-cols-[1fr_420px]">
                <section className="space-y-5">
                    <p className="text-sm font-semibold uppercase tracking-wide text-blue-800 dark:text-blue-300">{event.calendar_name}</p>
                    <h1 className="text-4xl font-bold tracking-tight">{event.name}</h1>
                    {event.tagline && <p className="text-xl text-muted-foreground">{event.tagline}</p>}

                    <div className="space-y-2 rounded-2xl border bg-white p-5 shadow-sm dark:bg-gray-900">
                        <p className="flex items-center gap-2">
                            <Clock className="h-4 w-4 text-blue-700" />
                            {fmt.when(event)}
                        </p>
                        {event.location && (
                            <p className="flex items-center gap-2">
                                <MapPin className="h-4 w-4 text-blue-700" />
                                {event.location}
                            </p>
                        )}
                        {event.online && (
                            <p className="flex items-center gap-2">
                                <Video className="h-4 w-4 text-blue-700" />
                                {t('Online')}
                            </p>
                        )}
                        {event.repeats && (
                            <p className="flex items-center gap-2 text-sm text-muted-foreground">
                                <Repeat className="h-4 w-4" />
                                {t('Part of a repeating series')}
                            </p>
                        )}
                        {event.members_only && (
                            <p className="flex items-center gap-2 text-sm text-muted-foreground">
                                <Lock className="h-4 w-4" />
                                {t('Members only')}
                            </p>
                        )}
                        <a href={event.ics} className="inline-flex items-center gap-1 pt-1 text-sm text-blue-700 hover:underline dark:text-blue-400">
                            <CalendarPlus className="h-4 w-4" />
                            {t('Add to my calendar')}
                        </a>
                    </div>

                    {event.description && <div className="whitespace-pre-line text-lg leading-relaxed">{event.description}</div>}
                </section>

                {registration.required && (
                    <aside>
                        <div className="sticky top-6 rounded-2xl border bg-white p-6 shadow-md dark:bg-gray-900">
                            {thanks ? (
                                <div className="space-y-3 py-6 text-center">
                                    <CheckCircle2 className="mx-auto h-12 w-12 text-green-600" />
                                    <h2 className="text-2xl font-semibold">{t('You’re registered, :name!', { name: thanks.first_name })}</h2>
                                    <p>
                                        {thanks.total > 0
                                            ? t(':count place(s), :amount paid.', { count: thanks.quantity, amount: money(thanks.total) })
                                            : t(':count place(s) reserved.', { count: thanks.quantity })}
                                    </p>
                                    {event.rsvp_message && <p className="whitespace-pre-line text-sm">{event.rsvp_message}</p>}
                                    <a href={event.ics} className="inline-flex items-center gap-1 text-sm text-blue-700 hover:underline">
                                        <CalendarPlus className="h-4 w-4" />
                                        {t('Add to my calendar')}
                                    </a>
                                </div>
                            ) : (
                                <>
                                    <h2 className="mb-4 flex items-center gap-2 text-xl font-semibold">
                                        <Ticket className="h-5 w-5 text-blue-700" />
                                        {t('Register')}
                                    </h2>
                                    {flash?.error && <div className="mb-4 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800">{t(flash.error)}</div>}
                                    {registration.spots_remaining !== null && registration.open && (
                                        <p className="mb-3 text-sm text-muted-foreground">{t(':count places left', { count: registration.spots_remaining })}</p>
                                    )}
                                    {!registration.open ? (
                                        <p className="text-sm">{t(registration.closed_reason ?? 'Registration is closed.')}</p>
                                    ) : !registration.guests_allowed ? (
                                        <p className="text-sm">
                                            {member ? (
                                                <Link href="/member/events" className="text-blue-700 hover:underline">
                                                    {t('Register from the member portal.')}
                                                </Link>
                                            ) : (
                                                t('This event is for members. Please log in to register.')
                                            )}
                                        </p>
                                    ) : stripePromise ? (
                                        <Elements stripe={stripePromise}>
                                            <RegistrationForm props={props} stripeReady />
                                        </Elements>
                                    ) : (
                                        <RegistrationForm props={props} stripeReady={false} />
                                    )}
                                </>
                            )}
                        </div>
                    </aside>
                )}
            </main>
        </div>
    );
}
