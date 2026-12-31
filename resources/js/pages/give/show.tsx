import { FormEvent, useRef, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { loadStripe, Stripe } from '@stripe/stripe-js';
import { Elements } from '@stripe/react-stripe-js';
import { StripeCard, Tokenizer } from '@/components/payments/stripe-card';
import { BankMandate, EcheckAccount, EcheckFields, emptyEcheckAccount, PayMethod, PayMethodToggle, payByStripeBank } from '@/components/payments/bank-account';
import { useTranslation } from '@/hooks/use-translation';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Dedication, DedicationFields, ProgressBar, useMoney } from '@/components/fundraising/shared';
import { CheckCircle2, HandHeart } from 'lucide-react';

interface Level {
    id: number;
    name: string;
    amount: number;
    description: string | null;
}

interface Props {
    campaign: {
        name: string;
        slug: string;
        description: string | null;
        goal: number;
        ends_on: string | null;
        accepting_gifts: boolean;
        gift_levels: Level[];
    };
    progress: { raised: number; committed: number; donor_count: number; percent: number | null };
    donorWall: { level: string; names: string[]; anonymous: number }[] | null;
    payment: { enabled: boolean; processor: string; achEnabled?: boolean; stripePublicKey: string | null };
    member: { first_name: string; last_name: string; email: string | null } | null;
    thanks: { amount: number; first_name: string; email: string | null; pending?: boolean; verification_url?: string | null } | null;
}

function GiveForm({ props, stripeReady, stripePromise }: { props: Props; stripeReady: boolean; stripePromise: Promise<Stripe | null> | null }) {
    const { campaign, payment, member } = props;
    const { t } = useTranslation();
    const money = useMoney();
    const { errors: pageErrors } = usePage().props as unknown as { errors: Record<string, string> };
    const errors = pageErrors ?? {};
    const tokenizerRef = useRef<Tokenizer | null>(null);
    const [amount, setAmount] = useState<string>(campaign.gift_levels[0] ? String(campaign.gift_levels[0].amount) : '');
    const [donor, setDonor] = useState({
        first_name: member?.first_name ?? '',
        last_name: member?.last_name ?? '',
        email: member?.email ?? '',
        phone: '',
        address_line_1: '',
        city: '',
        state: '',
        zip: '',
    });
    const [card, setCard] = useState({ card_number: '', expiration_date: '', cvv: '' });
    const [dedication, setDedication] = useState<Dedication>({ dedication_type: 'none', dedication_name: '', is_anonymous: false });
    const [website, setWebsite] = useState('');
    const [processing, setProcessing] = useState(false);
    const [cardError, setCardError] = useState('');
    const [method, setMethod] = useState<PayMethod>('card');
    const [account, setAccount] = useState<EcheckAccount>(emptyEcheckAccount);
    const [authorized, setAuthorized] = useState(false);
    const { organization } = usePage().props as unknown as { organization?: { name: string } };
    const bank = !!payment.achEnabled && method === 'bank';

    const set = (k: keyof typeof donor, v: string) => setDonor({ ...donor, [k]: v });

    const submit = async (e: FormEvent) => {
        e.preventDefault();
        setCardError('');
        setProcessing(true);
        let paymentFields: Record<string, string | boolean> = {};

        if (bank && payment.processor === 'stripe') {
            const result = await payByStripeBank(stripePromise ? await stripePromise : null, `/give/${campaign.slug}/bank-intent`, Number(amount), {
                name: `${donor.first_name} ${donor.last_name}`.trim(),
                email: donor.email,
            });
            if ('cancelled' in result || 'error' in result) {
                if ('error' in result) setCardError(t(result.error));
                setProcessing(false);
                return;
            }
            paymentFields = { method: 'bank', authorized, payment_intent_id: result.payment_intent_id };
        } else if (bank) {
            paymentFields = { method: 'bank', authorized, ...account };
        } else if (payment.processor === 'stripe') {
            const result = await tokenizerRef.current?.({ name: `${donor.first_name} ${donor.last_name}`.trim(), email: donor.email });
            if (!result || result.error) {
                setCardError(result?.error ?? t('The card form has not loaded yet.'));
                setProcessing(false);
                return;
            }
            paymentFields = { payment_method_id: result.payment_method_id ?? '' };
        } else {
            paymentFields = card;
        }

        router.post(
            `/give/${campaign.slug}`,
            { amount, ...donor, ...dedication, ...paymentFields, website },
            { preserveScroll: true, onFinish: () => setProcessing(false) },
        );
    };

    const err = (k: string) => errors[k] && <p className="text-sm text-red-600">{errors[k]}</p>;

    return (
        <form onSubmit={submit} className="space-y-5">
            <div className="space-y-2">
                <Label>{t('Choose an amount')}</Label>
                <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                    {campaign.gift_levels.map((l) => (
                        <button
                            type="button"
                            key={l.id}
                            onClick={() => setAmount(String(l.amount))}
                            className={`rounded-lg border px-3 py-2 text-start transition ${Number(amount) === l.amount ? 'border-blue-600 bg-blue-50 ring-2 ring-blue-600 dark:bg-blue-950' : 'hover:border-blue-400'}`}
                        >
                            <div className="font-semibold">{money(l.amount)}</div>
                            <div className="text-xs text-muted-foreground">{l.name}</div>
                        </button>
                    ))}
                </div>
                <div className="flex items-center gap-2">
                    <Label htmlFor="amount" className="whitespace-nowrap text-sm text-muted-foreground">
                        {t('Or enter an amount')}
                    </Label>
                    <Input id="amount" type="number" min="1" step="0.01" inputMode="decimal" value={amount} onChange={(e) => setAmount(e.target.value)} className="max-w-[160px]" />
                </div>
                {err('amount')}
            </div>

            <div className="grid gap-3 sm:grid-cols-2">
                <div className="space-y-1">
                    <Label htmlFor="first_name">{t('First name')}</Label>
                    <Input id="first_name" autoComplete="given-name" value={donor.first_name} onChange={(e) => set('first_name', e.target.value)} required />
                    {err('first_name')}
                </div>
                <div className="space-y-1">
                    <Label htmlFor="last_name">{t('Last name')}</Label>
                    <Input id="last_name" autoComplete="family-name" value={donor.last_name} onChange={(e) => set('last_name', e.target.value)} required />
                    {err('last_name')}
                </div>
                <div className="space-y-1">
                    <Label htmlFor="email">{t('Email (for your receipt)')}</Label>
                    <Input id="email" type="email" autoComplete="email" value={donor.email} onChange={(e) => set('email', e.target.value)} required />
                    {err('email')}
                </div>
                <div className="space-y-1">
                    <Label htmlFor="phone">{t('Phone (optional)')}</Label>
                    <Input id="phone" autoComplete="tel" value={donor.phone} onChange={(e) => set('phone', e.target.value)} />
                </div>
                {!member && (
                    <>
                        <div className="space-y-1 sm:col-span-2">
                            <Label htmlFor="address">{t('Mailing address (optional, for your year-end statement)')}</Label>
                            <Input id="address" autoComplete="street-address" value={donor.address_line_1} onChange={(e) => set('address_line_1', e.target.value)} />
                        </div>
                        <Input placeholder={t('City')} autoComplete="address-level2" value={donor.city} onChange={(e) => set('city', e.target.value)} aria-label={t('City')} />
                        <div className="grid grid-cols-2 gap-3">
                            <Input placeholder={t('State')} autoComplete="address-level1" value={donor.state} onChange={(e) => set('state', e.target.value)} aria-label={t('State')} />
                            <Input placeholder={t('ZIP')} autoComplete="postal-code" value={donor.zip} onChange={(e) => set('zip', e.target.value)} aria-label={t('ZIP')} />
                        </div>
                    </>
                )}
            </div>

            <DedicationFields value={dedication} onChange={setDedication} errors={errors} />

            {/* Hidden from people; bots fill it in. */}
            <input type="text" name="website" value={website} onChange={(e) => setWebsite(e.target.value)} className="hidden" tabIndex={-1} autoComplete="off" aria-hidden="true" />

            {payment.achEnabled && <PayMethodToggle value={method} onChange={setMethod} />}

            {bank && (
                <div className="space-y-3">
                    {payment.processor === 'stripe' ? (
                        <p className="text-sm text-muted-foreground">
                            {t('Stripe will open a window to link your bank: sign in to your bank, or enter your routing and account numbers and confirm two small deposits.')}
                        </p>
                    ) : (
                        <EcheckFields value={account} onChange={setAccount} errors={errors} />
                    )}
                    <BankMandate checked={authorized} onChange={setAuthorized} payee={organization?.name || t('the synagogue')} error={errors.authorized} />
                    {cardError && <p className="text-sm text-red-600">{cardError}</p>}
                </div>
            )}

            <div className={bank ? 'hidden' : 'space-y-2'}>
                <Label>{t('Card')}</Label>
                {payment.processor === 'stripe' && stripeReady && <StripeCard tokenizerRef={tokenizerRef} />}
                {payment.processor === 'authorize_net' && (
                    <div className="grid grid-cols-[1fr_110px_90px] gap-2">
                        <Input placeholder={t('Card number')} inputMode="numeric" autoComplete="cc-number" value={card.card_number} onChange={(e) => setCard({ ...card, card_number: e.target.value })} aria-label={t('Card number')} />
                        <Input placeholder="MM/YY" autoComplete="cc-exp" value={card.expiration_date} onChange={(e) => setCard({ ...card, expiration_date: e.target.value })} aria-label={t('Expiration')} />
                        <Input placeholder="CVV" inputMode="numeric" autoComplete="cc-csc" value={card.cvv} onChange={(e) => setCard({ ...card, cvv: e.target.value })} aria-label="CVV" />
                    </div>
                )}
                {cardError && <p className="text-sm text-red-600">{cardError}</p>}
                {(errors.card_number || errors.payment_method_id) && <p className="text-sm text-red-600">{errors.card_number ?? errors.payment_method_id}</p>}
            </div>

            <Button type="submit" size="lg" className="w-full" disabled={processing || !(Number(amount) >= 1) || (bank && !authorized)}>
                {processing ? t('Processing...') : t('Give :amount', { amount: Number(amount) >= 1 ? money(amount) : '' })}
            </Button>
            <p className="text-center text-xs text-muted-foreground">
                {bank
                    ? t('Bank gifts take 3 to 5 business days to clear. Your receipt is emailed once it does.')
                    : t('Your card details go straight to our payment processor. A receipt is emailed to you.')}
            </p>
        </form>
    );
}

export default function GivePage(props: Props) {
    const { campaign, progress, donorWall, payment, thanks } = props;
    const { t } = useTranslation();
    const money = useMoney();
    const { flash, organization, auth } = usePage().props as unknown as {
        flash?: { error?: string | null };
        organization?: { name: string };
        auth?: { user?: unknown };
    };
    const [stripePromise] = useState<Promise<Stripe | null> | null>(() =>
        payment.enabled && payment.processor === 'stripe' && payment.stripePublicKey ? loadStripe(payment.stripePublicKey) : null,
    );

    const canGive = campaign.accepting_gifts && payment.enabled;

    return (
        <div className="min-h-screen bg-gradient-to-b from-blue-50 to-white text-gray-900 dark:from-gray-950 dark:to-gray-900 dark:text-gray-100">
            <Head title={campaign.name} />
            <header className="mx-auto max-w-5xl px-4 pt-8 text-sm font-medium text-blue-800 dark:text-blue-300">{organization?.name}</header>
            <main className="mx-auto grid max-w-5xl gap-8 px-4 py-6 lg:grid-cols-[1fr_440px]">
                <section className="space-y-6">
                    <h1 className="text-4xl font-bold tracking-tight">{campaign.name}</h1>
                    <div className="rounded-2xl border bg-white p-5 shadow-sm dark:bg-gray-900">
                        <div className="flex items-baseline justify-between gap-2">
                            <span className="text-3xl font-bold text-blue-700 dark:text-blue-400">{money(progress.committed)}</span>
                            {campaign.goal > 0 && <span className="text-muted-foreground">{t('of :goal goal', { goal: money(campaign.goal) })}</span>}
                        </div>
                        {campaign.goal > 0 && <ProgressBar className="mt-3 h-4" value={progress.committed} goal={campaign.goal} />}
                        <div className="mt-2 flex justify-between text-sm text-muted-foreground">
                            <span>{t(progress.donor_count === 1 ? ':count donor' : ':count donors', { count: progress.donor_count })}</span>
                            {campaign.ends_on && <span>{t('Through :date', { date: new Date(campaign.ends_on + 'T00:00:00').toLocaleDateString() })}</span>}
                        </div>
                    </div>
                    {campaign.description && <div className="whitespace-pre-line text-lg leading-relaxed">{campaign.description}</div>}

                    {campaign.gift_levels.some((l) => l.description) && (
                        <ul className="space-y-2">
                            {campaign.gift_levels
                                .filter((l) => l.description)
                                .map((l) => (
                                    <li key={l.id} className="text-sm">
                                        <span className="font-semibold">
                                            {l.name} ({money(l.amount)})
                                        </span>{' '}
                                        — {l.description}
                                    </li>
                                ))}
                        </ul>
                    )}

                    {donorWall && donorWall.length > 0 && (
                        <div className="space-y-4">
                            <h2 className="text-2xl font-semibold">{t('With thanks to')}</h2>
                            {donorWall.map((g) => (
                                <div key={g.level}>
                                    <h3 className="text-sm font-semibold uppercase tracking-wide text-blue-800 dark:text-blue-300">{t(g.level)}</h3>
                                    <p className="mt-1 leading-relaxed">
                                        {g.names.join(' · ')}
                                        {g.anonymous > 0 && <span className="text-muted-foreground">{`${g.names.length ? ' · ' : ''}${t(':count anonymous', { count: g.anonymous })}`}</span>}
                                    </p>
                                </div>
                            ))}
                        </div>
                    )}
                </section>

                <aside>
                    <div className="sticky top-6 rounded-2xl border bg-white p-6 shadow-md dark:bg-gray-900">
                        {thanks ? (
                            <div className="space-y-3 py-6 text-center">
                                <CheckCircle2 className="mx-auto h-12 w-12 text-green-600" />
                                <h2 className="text-2xl font-semibold">{t('Thank you, :name!', { name: thanks.first_name })}</h2>
                                {thanks.pending ? (
                                    <>
                                        <p>{t('Your bank gift of :amount is on its way.', { amount: money(thanks.amount) })}</p>
                                        {thanks.verification_url ? (
                                            <p className="text-sm">
                                                {t('To finish, confirm the two small deposits Stripe sends to your account in 1 to 2 business days.')}{' '}
                                                <a href={thanks.verification_url} target="_blank" rel="noopener noreferrer" className="text-blue-700 hover:underline">
                                                    {t('Confirm deposits')}
                                                </a>
                                            </p>
                                        ) : (
                                            thanks.email && <p className="text-sm text-muted-foreground">{t('Bank payments take 3 to 5 business days to clear. We will email your receipt to :email then.', { email: thanks.email })}</p>
                                        )}
                                    </>
                                ) : (
                                    <>
                                        <p>{t('We received your gift of :amount.', { amount: money(thanks.amount) })}</p>
                                        {thanks.email && <p className="text-sm text-muted-foreground">{t('A receipt is on its way to :email.', { email: thanks.email })}</p>}
                                    </>
                                )}
                                <Button variant="outline" onClick={() => router.get(`/give/${campaign.slug}`)}>
                                    {t('Give again')}
                                </Button>
                            </div>
                        ) : (
                            <>
                                <h2 className="mb-4 flex items-center gap-2 text-xl font-semibold">
                                    <HandHeart className="h-5 w-5 text-blue-700" />
                                    {t('Give')}
                                </h2>
                                {flash?.error && <div className="mb-4 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800">{flash.error}</div>}
                                {canGive ? (
                                    stripePromise ? (
                                        <Elements stripe={stripePromise}>
                                            <GiveForm props={props} stripeReady stripePromise={stripePromise} />
                                        </Elements>
                                    ) : (
                                        <GiveForm props={props} stripeReady={false} stripePromise={null} />
                                    )
                                ) : (
                                    <div className="space-y-3 text-sm">
                                        <p>
                                            {campaign.accepting_gifts
                                                ? t('Online giving is not available right now. Please contact the office to give or pledge.')
                                                : t('This campaign is not accepting gifts right now.')}
                                        </p>
                                        {campaign.accepting_gifts && auth?.user ? (
                                            <Link href="/member/pledges" className="text-blue-700 hover:underline">
                                                {t('Members can make a pledge from the member portal.')}
                                            </Link>
                                        ) : null}
                                    </div>
                                )}
                            </>
                        )}
                    </div>
                </aside>
            </main>
        </div>
    );
}
