import { formatSlotTime, type Slot } from '@/components/sign-ups/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import { type SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';

export interface MySignUp {
    id: number;
    slot: Slot;
    form: { id: number; name: string };
    invoice: { id: number; invoice_number: string; status: string } | null;
    can_cancel: boolean;
}

/** The member's own upcoming slots, with their invoices and a way to cancel. */
export default function MySignUps({ signUps, showSheet = false }: Readonly<{ signUps: MySignUp[]; showSheet?: boolean }>) {
    const { t, locale } = useTranslation();
    const { onlinePayments } = usePage<SharedData>().props;

    if (signUps.length === 0) return null;

    const cancel = (signUp: MySignUp) => {
        if (confirm(t('Cancel this sign-up? Someone else will be able to take it.'))) {
            router.delete(`/member/sign-ups/claims/${signUp.id}`, { preserveScroll: true });
        }
    };

    return (
        <Card>
            <CardHeader><CardTitle className="text-lg">{t('What you signed up for')}</CardTitle></CardHeader>
            <CardContent>
                <ul className="divide-y">
                    {signUps.map((signUp) => (
                        <li key={signUp.id} className="flex flex-wrap items-center justify-between gap-2 py-3 first:pt-0 last:pb-0">
                            <div>
                                <p className="font-medium">
                                    {signUp.slot.label}
                                    {showSheet && (
                                        <Link href={`/member/sign-ups/${signUp.form.id}`} className="font-normal text-primary hover:underline"> · {signUp.form.name}</Link>
                                    )}
                                </p>
                                <p className="text-sm text-muted-foreground">{formatSlotTime(signUp.slot, locale)}</p>
                            </div>
                            <div className="flex flex-wrap items-center gap-3 text-sm">
                                {signUp.invoice && (
                                    <Link href={`/member/invoices/${signUp.invoice.id}`} className="text-primary hover:underline">{signUp.invoice.invoice_number}</Link>
                                )}
                                {signUp.invoice?.status === 'paid' && <Badge variant="secondary">{t('Paid')}</Badge>}
                                {signUp.invoice && !['paid', 'cancelled'].includes(signUp.invoice.status) && onlinePayments && (
                                    <Link href={`/member/invoices/${signUp.invoice.id}/pay`} className="font-medium text-primary hover:underline">{t('Pay now')}</Link>
                                )}
                                {signUp.can_cancel && <Button variant="outline" size="sm" onClick={() => cancel(signUp)}>{t('Cancel sign-up')}</Button>}
                            </div>
                        </li>
                    ))}
                </ul>
            </CardContent>
        </Card>
    );
}
