import AsyncMemberSelect from '@/components/async-member-select';
import FlashMessages from '@/components/seating/flash-messages';
import { type CareAlert, formatSlotTime, type Slot } from '@/components/sign-ups/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency } from '@/lib/utils';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Edit, FileText, Heart } from 'lucide-react';
import { useState } from 'react';

interface SheetSlot extends Slot {
    claim: {
        id: number;
        price: string;
        member: { id: number; first_name: string; last_name: string; email: string | null };
        invoice: { id: number; invoice_number: string; status: string } | null;
        reminded_at: string | null;
    } | null;
}

interface Props {
    form: {
        id: number;
        name: string;
        description: string | null;
        is_active: boolean;
        reminder_days: number | null;
        has_questions: boolean;
        gl_account: string | null;
    };
    slots: SheetSlot[];
    careAlert: CareAlert | null;
    canSeeInvoices: boolean;
}

export default function SignUpSheet({ form, slots, careAlert, canSeeInvoices }: Readonly<Props>) {
    const { t, locale } = useTranslation();
    const { currency } = usePage<SharedData>().props;
    const [filling, setFilling] = useState<SheetSlot | null>(null);
    const [member, setMember] = useState<{ id: number; first_name: string; last_name: string } | null>(null);
    const [processing, setProcessing] = useState(false);

    const taken = slots.filter((slot) => slot.claim).length;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Dashboard', href: '/dashboard' },
        { title: 'Forms', href: '/admin/forms' },
        { title: form.name, href: `/admin/forms/${form.id}` },
    ];

    const open = (slot: SheetSlot) => {
        setMember(null);
        setFilling(slot);
    };

    const signUp = () => {
        if (!filling || !member) return;
        setProcessing(true);
        router.post(`/admin/forms/${form.id}/slots/${filling.id}/claim`, { member_id: member.id }, {
            preserveScroll: true,
            onSuccess: () => setFilling(null),
            onFinish: () => setProcessing(false),
        });
    };

    const release = (slot: SheetSlot) => {
        const question = slot.claim?.invoice
            ? t('Free this slot? An unpaid charge is taken off invoice :number. A paid one stays, for you to refund or adjust.', { number: slot.claim.invoice.invoice_number })
            : t('Free this slot so someone else can take it?');
        if (confirm(question)) router.delete(`/admin/forms/${form.id}/slots/${slot.id}/claim`, { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={form.name} />

            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <div className="flex flex-wrap items-center gap-3">
                            <h1 className="text-3xl font-bold">{form.name}</h1>
                            <Badge variant={form.is_active ? 'default' : 'secondary'}>{form.is_active ? t('Open to members') : t('Closed')}</Badge>
                        </div>
                        {form.description && <p className="mt-2 whitespace-pre-line text-muted-foreground">{form.description}</p>}
                    </div>
                    <div className="flex gap-2">
                        {form.has_questions && (
                            <Button asChild variant="outline">
                                <Link href={`/admin/forms/${form.id}/submissions`}><FileText className="me-2 h-4 w-4" />{t('Answers')}</Link>
                            </Button>
                        )}
                        <Button asChild>
                            <Link href={`/admin/forms/${form.id}/edit`}><Edit className="me-2 h-4 w-4" />{t('Edit')}</Link>
                        </Button>
                    </div>
                </div>

                <FlashMessages />

                <div className="flex flex-wrap gap-x-6 gap-y-1 text-sm text-muted-foreground">
                    <span>{t(':taken of :total slots taken', { taken, total: slots.length })}</span>
                    <span>{form.reminder_days === null ? t('No reminder emails') : t('Reminder emails :days days before', { days: form.reminder_days })}</span>
                    {form.gl_account && <span>{t('Paid slots go to :account', { account: form.gl_account })}</span>}
                    {careAlert && (
                        <Link href={`/admin/notes/${careAlert.id}`} className="inline-flex items-center text-primary hover:underline">
                            <Heart className="me-1 h-4 w-4" />
                            {[careAlert.member, careAlert.alert].filter(Boolean).join(' · ')}
                        </Link>
                    )}
                </div>

                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-sm">
                        <thead className="border-b bg-muted/50 text-start text-muted-foreground">
                            <tr>
                                {['Date', 'Slot', 'Price', 'Signed up', 'Invoice'].map((heading) => (
                                    <th key={heading} className="whitespace-nowrap px-4 py-2 text-start font-medium">{t(heading)}</th>
                                ))}
                                <th className="px-4 py-2"><span className="sr-only">{t('Actions')}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            {slots.map((slot) => (
                                <tr key={slot.id} className="border-b last:border-0">
                                    <td className="whitespace-nowrap px-4 py-2">{formatSlotTime(slot, locale)}</td>
                                    <td className="px-4 py-2 font-medium">{slot.label}</td>
                                    <td className="px-4 py-2 tabular-nums">{Number(slot.price) > 0 ? formatCurrency(slot.price, currency) : t('Free')}</td>
                                    <td className="px-4 py-2">
                                        {slot.claim ? (
                                            <Link href={`/admin/members/${slot.claim.member.id}`} className="text-primary hover:underline">
                                                {slot.claim.member.first_name} {slot.claim.member.last_name}
                                            </Link>
                                        ) : <span className="text-muted-foreground">{t('Open')}</span>}
                                    </td>
                                    <td className="whitespace-nowrap px-4 py-2">
                                        {slot.claim?.invoice ? (
                                            <span className="inline-flex items-center gap-2">
                                                {canSeeInvoices
                                                    ? <Link href={`/admin/invoices/${slot.claim.invoice.id}`} className="text-primary hover:underline">{slot.claim.invoice.invoice_number}</Link>
                                                    : slot.claim.invoice.invoice_number}
                                                <Badge variant="outline">{t(slot.claim.invoice.status)}</Badge>
                                            </span>
                                        ) : '—'}
                                    </td>
                                    <td className="px-4 py-2 text-end">
                                        {slot.claim
                                            ? <Button variant="ghost" size="sm" onClick={() => release(slot)}>{t('Free slot')}</Button>
                                            : <Button variant="outline" size="sm" onClick={() => open(slot)}>{t('Sign someone up')}</Button>}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>

            <Dialog open={filling !== null} onOpenChange={(isOpen) => !isOpen && setFilling(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{t('Sign someone up')}</DialogTitle>
                        <DialogDescription>
                            {filling && `${filling.label}, ${formatSlotTime(filling, locale)}`}
                            {filling && Number(filling.price) > 0 && ` · ${t('They will be invoiced :amount.', { amount: formatCurrency(filling.price, currency) })}`}
                        </DialogDescription>
                    </DialogHeader>
                    {/* onSelect, since with onChange the box searches again for the chosen name and its list covers the buttons. */}
                    <AsyncMemberSelect onSelect={setMember} placeholder={t('Search members...')} />
                    {member && <p className="text-sm font-medium">{member.first_name} {member.last_name}</p>}
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setFilling(null)}>{t('Cancel')}</Button>
                        <Button disabled={!member || processing} onClick={signUp}>{t('Sign up')}</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
