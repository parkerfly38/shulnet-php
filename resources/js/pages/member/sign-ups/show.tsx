import { type FormField } from '@/components/form-builder';
import FormRenderer from '@/components/form-renderer';
import FlashMessages from '@/components/seating/flash-messages';
import MySignUps, { type MySignUp } from '@/components/sign-ups/my-sign-ups';
import { formatSlotTime, type Slot } from '@/components/sign-ups/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency } from '@/lib/utils';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface Props {
    form: { id: number; name: string; description: string | null; schema: FormField[]; is_active: boolean };
    slots: (Slot & { is_taken: boolean })[];
    mine: MySignUp[];
}

type SignUpData = {
    slot_ids: number[];
    payment_option: 'pay_now' | 'invoice';
    answers: Record<string, string | boolean | string[]>;
};

export default function MemberSignUpsShow({ form, slots, mine }: Readonly<Props>) {
    const { t, locale } = useTranslation();
    const { currency, onlinePayments } = usePage<SharedData>().props;
    const { data, setData, post, processing, errors, reset } = useForm<SignUpData>({
        slot_ids: [],
        payment_option: onlinePayments ? 'pay_now' : 'invoice',
        answers: {},
    });

    const mySlots = new Set(mine.map((signUp) => signUp.slot.id));
    // A slot picked here may since have been taken.
    const chosen = slots.filter((slot) => data.slot_ids.includes(slot.id) && !slot.is_taken);
    const total = chosen.reduce((sum, slot) => sum + Number(slot.price), 0);
    const problems = errors as Record<string, string>;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'My Dashboard', href: '/member/dashboard' },
        { title: 'Sign-ups', href: '/member/sign-ups' },
        { title: form.name, href: `/member/sign-ups/${form.id}` },
    ];

    const toggle = (id: number, on: boolean) => {
        const open = chosen.map((slot) => slot.id).filter((slotId) => slotId !== id);
        setData('slot_ids', on ? [...open, id] : open);
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        post(`/member/sign-ups/${form.id}`, {
            preserveScroll: true,
            onSuccess: (page) => {
                // A refused sign-up comes back with a message; keep the answers for another try.
                if (!(page.props.flash as { error?: string | null } | undefined)?.error) reset();
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={form.name} />

            <div className="flex h-full max-w-3xl flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">{form.name}</h1>
                    {form.description && <p className="mt-1 whitespace-pre-line text-muted-foreground">{form.description}</p>}
                </div>

                <FlashMessages />
                <MySignUps signUps={mine} />

                {form.is_active ? (
                    <form onSubmit={submit} className="space-y-4">
                        <Card>
                            <CardHeader><CardTitle className="text-lg">{t('Choose a slot')}</CardTitle></CardHeader>
                            <CardContent>
                                {slots.length === 0 && <p className="text-sm text-muted-foreground">{t('There are no more dates on this sheet.')}</p>}
                                <ul className="divide-y">
                                    {slots.map((slot) => (
                                        <li key={slot.id} className={`flex items-center gap-3 py-3 ${slot.is_taken ? 'text-muted-foreground' : ''}`}>
                                            <Checkbox id={`slot-${slot.id}`} disabled={slot.is_taken} checked={!slot.is_taken && data.slot_ids.includes(slot.id)}
                                                onCheckedChange={(checked) => toggle(slot.id, checked === true)} />
                                            <Label htmlFor={`slot-${slot.id}`} className="block flex-1 leading-normal">
                                                <span className="block font-medium">{slot.label}</span>
                                                <span className="block font-normal text-muted-foreground">{formatSlotTime(slot, locale)}</span>
                                            </Label>
                                            {slot.is_taken
                                                ? <Badge variant="secondary">{mySlots.has(slot.id) ? t('Yours') : t('Taken')}</Badge>
                                                : Number(slot.price) > 0 && <span className="tabular-nums">{formatCurrency(slot.price, currency)}</span>}
                                        </li>
                                    ))}
                                </ul>
                                {problems.slot_ids && <p className="text-sm text-red-600">{problems.slot_ids}</p>}
                            </CardContent>
                        </Card>

                        {chosen.length > 0 && (
                            <Card>
                                <CardContent className="space-y-6 pt-6">
                                    {form.schema.length > 0 && (
                                        <FormRenderer
                                            fields={form.schema}
                                            values={data.answers}
                                            onChange={(id, value) => setData('answers', { ...data.answers, [id]: value } as SignUpData['answers'])}
                                            errors={Object.fromEntries(form.schema.map((field) => [field.id, problems[`answers.${field.id}`]]).filter(([, message]) => message))}
                                        />
                                    )}
                                    {total > 0 && (
                                        <div className="space-y-3">
                                            <p className="flex justify-between font-semibold">
                                                <span>{t('Total')}</span><span className="tabular-nums">{formatCurrency(total, currency)}</span>
                                            </p>
                                            {onlinePayments ? (
                                                <fieldset className="space-y-2 text-sm">
                                                    <legend className="mb-2 font-medium">{t('Payment')}</legend>
                                                    {([['pay_now', t('Pay now')], ['invoice', t('Add to my account and pay later')]] as const).map(([option, label]) => (
                                                        <label key={option} className="flex items-center gap-2">
                                                            <input type="radio" name="payment_option" checked={data.payment_option === option} onChange={() => setData('payment_option', option)} />
                                                            {label}
                                                        </label>
                                                    ))}
                                                </fieldset>
                                            ) : <p className="text-sm text-muted-foreground">{t('An invoice will be added to your account.')}</p>}
                                        </div>
                                    )}
                                    <Button type="submit" className="w-full" disabled={processing}>
                                        {total > 0 && onlinePayments && data.payment_option === 'pay_now' ? t('Sign up and pay') : t('Sign up')}
                                    </Button>
                                </CardContent>
                            </Card>
                        )}
                    </form>
                ) : <p className="text-muted-foreground">{t('This sign-up sheet is closed.')}</p>}
            </div>
        </AppLayout>
    );
}
