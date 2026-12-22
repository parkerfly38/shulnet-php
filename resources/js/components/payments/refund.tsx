import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useTranslation } from '@/hooks/use-translation';
import { formatCurrency } from '@/lib/utils';
import { Payment } from '@/types';
import { router, useForm } from '@inertiajs/react';
import { Undo2 } from 'lucide-react';
import React, { useRef, useState } from 'react';

/** What can be done with one payment, worked out by the server. */
export interface RefundInfo {
    refundable: number;
    /** The processor that can return the money, or null when the office has to. */
    processor: string | null;
    /** An unclear refund that staff have to look up. */
    needs_answer: boolean;
}

const PROCESSORS: Record<string, string> = { stripe: 'Stripe', authorize_net: 'Authorize.Net', paypal: 'PayPal' };

/** Not crypto.randomUUID(), which browsers offer only over https. */
function newKey(): string {
    const b = crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 0x0f) | 0x40;
    b[8] = (b[8] & 0x3f) | 0x80;
    const hex = Array.from(b, (n) => n.toString(16).padStart(2, '0')).join('');
    return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-');
}

/** The refund button and form for a payment. Shows nothing when there is nothing left to refund. */
export function RefundButton({ payment, info, currency }: { payment: Payment; info: RefundInfo; currency: string }) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const sent = useRef(false);
    const { data, setData, post, processing, errors, clearErrors } = useForm({ amount: '', reason: '', method: 'original', request_key: '' });

    if (info.refundable <= 0) return null;

    const toggle = (next: boolean) => {
        if (processing) return;
        if (next) {
            clearErrors();
            setData({ amount: info.refundable.toFixed(2), reason: '', method: info.processor ? 'original' : 'manual', request_key: newKey() });
        }
        setOpen(next);
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        if (processing) return;
        post(`/admin/payments/${payment.id}/refund`, {
            onSuccess: () => {
                sent.current = true;
                setOpen(false);
            },
        });
    };

    // The page says at the top whether the refund went through, so go there rather than back to the button.
    const showOutcome = (e: Event) => {
        if (!sent.current) return;
        sent.current = false;
        e.preventDefault();
        window.scrollTo({ top: 0 });
    };

    const processor = info.processor ? PROCESSORS[info.processor] : null;

    return (
        <Dialog open={open} onOpenChange={toggle}>
            <DialogTrigger asChild>
                <Button variant="outline" size="sm">
                    <Undo2 className="me-2 h-4 w-4" />
                    {t('Refund')}
                </Button>
            </DialogTrigger>
            <DialogContent onCloseAutoFocus={showOutcome}>
                <form onSubmit={submit}>
                    <DialogHeader>
                        <DialogTitle>{t('Refund payment')}</DialogTitle>
                        <DialogDescription>
                            {t('The invoice balance goes back up by the amount refunded, and any campaign gift this payment made is reduced.')}
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-4 py-4">
                        <div className="grid gap-2">
                            <Label htmlFor="refund-amount">{t('Amount')}</Label>
                            <Input
                                id="refund-amount"
                                type="number"
                                step="0.01"
                                min="0.01"
                                max={info.refundable}
                                required
                                value={data.amount}
                                onChange={(e) => setData('amount', e.target.value)}
                            />
                            <p className="text-xs text-muted-foreground">
                                {t('Up to :amount can be refunded.', { amount: formatCurrency(info.refundable, currency) })}
                            </p>
                            <InputError message={errors.amount} />
                        </div>
                        {processor ? (
                            <div className="grid gap-2">
                                <Label htmlFor="refund-method">{t('How to return the money')}</Label>
                                <Select value={data.method} onValueChange={(value) => setData('method', value)}>
                                    <SelectTrigger id="refund-method">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="original">{t('Send it back through :processor', { processor })}</SelectItem>
                                        <SelectItem value="manual">{t('Record only: the money was returned another way')}</SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.method} />
                            </div>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                {t('This payment was not taken online. Return the money yourself, by check for example; this only records it.')}
                            </p>
                        )}
                        <div className="grid gap-2">
                            <Label htmlFor="refund-reason">{t('Reason')}</Label>
                            <Textarea
                                id="refund-reason"
                                required
                                maxLength={500}
                                rows={3}
                                value={data.reason}
                                onChange={(e) => setData('reason', e.target.value)}
                            />
                            <InputError message={errors.reason} />
                        </div>
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => toggle(false)} disabled={processing}>
                            {t('Cancel')}
                        </Button>
                        <Button type="submit" variant="destructive" disabled={processing}>
                            {processing ? t('Refunding...') : t('Refund')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** Why and by whom a refund was made and, when its outcome is unclear, the question staff have to answer. */
export function RefundDetails({ refund, info }: { refund: Payment; info: RefundInfo }) {
    const { t } = useTranslation();
    const [sending, setSending] = useState(false);

    const answer = (wentThrough: boolean) =>
        router.post(
            `/admin/payments/${refund.id}/refund/answer`,
            { went_through: wentThrough },
            { onStart: () => setSending(true), onFinish: () => setSending(false) },
        );

    return (
        <>
            {refund.refund_reason && (
                <p className="mt-1">
                    <span className="font-medium">{t('Reason:')}</span> {refund.refund_reason}
                </p>
            )}
            {refund.refunded_by && (
                <p className="mt-1">
                    <span className="font-medium">{t('Refunded by:')}</span> {refund.refunded_by.name}
                </p>
            )}
            {info.needs_answer && (
                <div className="mt-2 space-y-2 rounded border border-yellow-300 bg-yellow-50 p-2 text-yellow-900 dark:bg-yellow-900/20 dark:text-yellow-200">
                    <p>{t('We could not confirm this refund. Look it up in your payment processor. Did it go through?')}</p>
                    <div className="flex gap-2">
                        <Button size="sm" variant="outline" disabled={sending} onClick={() => answer(true)}>
                            {t('Yes, it was refunded')}
                        </Button>
                        <Button size="sm" variant="outline" disabled={sending} onClick={() => answer(false)}>
                            {t('No, it was not')}
                        </Button>
                    </div>
                </div>
            )}
        </>
    );
}
