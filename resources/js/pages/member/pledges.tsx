import { FormEvent, useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { useTranslation } from '@/hooks/use-translation';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import FlashMessages from '@/components/seating/flash-messages';
import { DedicationFields, METHOD_LABELS, SCHEDULE_LABELS, StatusBadge, useMoney } from '@/components/fundraising/shared';
import { type BreadcrumbItem } from '@/types';

interface PledgeInvoice {
    id: number;
    invoice_number: string;
    due_date: string;
    total: number;
    balance: number;
    status: string;
}

interface Pledge {
    id: number;
    campaign: string;
    amount: number;
    paid: number;
    balance: number;
    status: string;
    schedule: string;
    installments: number;
    pledged_on: string;
    dedication: string | null;
    invoices: PledgeInvoice[];
}

interface OpenCampaign {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    is_public: boolean;
    gift_levels: { name: string; amount: number }[];
}

interface Props {
    pledges: Pledge[];
    gifts: { id: number; campaign: string; amount: number; received_on: string; method: string }[];
    campaigns: OpenCampaign[];
}

function PledgeForm({ campaign }: { campaign: OpenCampaign }) {
    const { t } = useTranslation();
    const money = useMoney();
    const { data, setData, post, processing, errors, reset } = useForm({
        campaign_id: campaign.id,
        amount: campaign.gift_levels[0] ? String(campaign.gift_levels[0].amount) : '',
        schedule: 'one_time',
        installments: '12',
        dedication_type: 'none',
        dedication_name: '',
        is_anonymous: false,
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        post('/member/pledges', { preserveScroll: true, onSuccess: () => reset() });
    };

    return (
        <form onSubmit={submit} className="space-y-4">
            {campaign.gift_levels.length > 0 && (
                <div className="flex flex-wrap gap-2">
                    {campaign.gift_levels.map((l) => (
                        <button
                            key={l.name}
                            type="button"
                            onClick={() => setData('amount', String(l.amount))}
                            className={`rounded-lg border px-3 py-1.5 text-sm ${Number(data.amount) === l.amount ? 'border-blue-600 bg-blue-50 dark:bg-blue-950' : 'hover:border-blue-400'}`}
                        >
                            <span className="font-semibold">{money(l.amount)}</span> <span className="text-muted-foreground">{l.name}</span>
                        </button>
                    ))}
                </div>
            )}
            <div className="grid gap-3 sm:grid-cols-3">
                <div className="space-y-1">
                    <Label>{t('Pledge amount')}</Label>
                    <Input type="number" min="1" step="0.01" value={data.amount} onChange={(e) => setData('amount', e.target.value)} />
                    {errors.amount && <p className="text-sm text-red-600">{errors.amount}</p>}
                </div>
                <div className="space-y-1">
                    <Label>{t('How to pay')}</Label>
                    <Select value={data.schedule} onValueChange={(v) => setData('schedule', v)}>
                        <SelectTrigger>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {Object.entries(SCHEDULE_LABELS).map(([k, v]) => (
                                <SelectItem key={k} value={k}>
                                    {t(v)}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
                {data.schedule !== 'one_time' && (
                    <div className="space-y-1">
                        <Label>{t('Number of payments')}</Label>
                        <Input type="number" min="2" max="36" value={data.installments} onChange={(e) => setData('installments', e.target.value)} />
                        {errors.installments && <p className="text-sm text-red-600">{errors.installments}</p>}
                    </div>
                )}
            </div>
            <DedicationFields
                value={{ dedication_type: data.dedication_type, dedication_name: data.dedication_name, is_anonymous: data.is_anonymous }}
                onChange={(v) => setData({ ...data, ...v })}
                errors={errors as Record<string, string>}
            />
            <p className="text-sm text-muted-foreground">{t('Your pledge is added to your invoices, where you can pay it now or on schedule.')}</p>
            <Button type="submit" disabled={processing}>
                {t('Make my pledge')}
            </Button>
        </form>
    );
}

export default function MemberPledges({ pledges, gifts, campaigns }: Props) {
    const { t } = useTranslation();
    const money = useMoney();
    const [openCampaign, setOpenCampaign] = useState<number | null>(campaigns.length === 1 ? campaigns[0].id : null);
    const breadcrumbs: BreadcrumbItem[] = [{ title: 'My Pledges', href: '/member/pledges' }];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('My Pledges')} />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">{t('My Pledges')}</h1>
                    <p className="mt-1 text-muted-foreground">{t('Your pledges and gifts to synagogue campaigns.')}</p>
                </div>
                <FlashMessages />

                {campaigns.map((c) => (
                    <Card key={c.id} className="border-blue-200 dark:border-blue-900">
                        <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-2">
                            <div>
                                <CardTitle>{c.name}</CardTitle>
                                {c.description && <CardDescription className="mt-1 line-clamp-3 whitespace-pre-line">{c.description}</CardDescription>}
                            </div>
                            <div className="flex gap-2">
                                {c.is_public && (
                                    <a href={`/give/${c.slug}`}>
                                        <Button variant="outline">{t('Give now by card')}</Button>
                                    </a>
                                )}
                                {openCampaign !== c.id && <Button onClick={() => setOpenCampaign(c.id)}>{t('Make a pledge')}</Button>}
                            </div>
                        </CardHeader>
                        {openCampaign === c.id && (
                            <CardContent>
                                <PledgeForm campaign={c} />
                            </CardContent>
                        )}
                    </Card>
                ))}

                <Card>
                    <CardHeader>
                        <CardTitle>{t('My pledges')}</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {pledges.length === 0 && <p className="text-muted-foreground">{t('You have no pledges.')}</p>}
                        {pledges.map((p) => (
                            <div key={p.id} className="rounded-lg border p-4">
                                <div className="flex flex-wrap items-start justify-between gap-2">
                                    <div>
                                        <div className="font-semibold">{p.campaign}</div>
                                        <div className="text-sm text-muted-foreground">
                                            {t('Pledged :date', { date: p.pledged_on })} · {t(SCHEDULE_LABELS[p.schedule] ?? p.schedule)}
                                            {p.schedule !== 'one_time' ? ` × ${p.installments}` : ''}
                                            {p.dedication ? ` · ${p.dedication}` : ''}
                                        </div>
                                    </div>
                                    <StatusBadge status={p.status} />
                                </div>
                                <div className="mt-3 grid grid-cols-3 gap-2 text-sm">
                                    <div>
                                        <div className="text-muted-foreground">{t('Pledged')}</div>
                                        <div className="font-medium">{money(p.amount)}</div>
                                    </div>
                                    <div>
                                        <div className="text-muted-foreground">{t('Paid')}</div>
                                        <div className="font-medium">{money(p.paid)}</div>
                                    </div>
                                    <div>
                                        <div className="text-muted-foreground">{t('Remaining')}</div>
                                        <div className="font-medium">{money(p.balance)}</div>
                                    </div>
                                </div>
                                {p.invoices.some((i) => i.balance > 0 && i.status !== 'cancelled') && (
                                    <ul className="mt-3 divide-y rounded-md border text-sm">
                                        {p.invoices
                                            .filter((i) => i.balance > 0 && i.status !== 'cancelled')
                                            .map((i) => (
                                                <li key={i.id} className="flex items-center justify-between gap-2 px-3 py-2">
                                                    <span>
                                                        {t('Due :date', { date: i.due_date })} · {money(i.balance)}
                                                    </span>
                                                    <Link href={`/member/invoices/${i.id}`}>
                                                        <Button size="sm" variant="outline">
                                                            {t('View & pay')}
                                                        </Button>
                                                    </Link>
                                                </li>
                                            ))}
                                    </ul>
                                )}
                            </div>
                        ))}
                    </CardContent>
                </Card>

                {gifts.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('My gifts')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <table className="w-full text-sm">
                                <tbody>
                                    {gifts.map((g) => (
                                        <tr key={g.id} className="border-b last:border-0">
                                            <td className="py-2">{g.received_on}</td>
                                            <td className="py-2">{g.campaign}</td>
                                            <td className="py-2 text-muted-foreground">{t(METHOD_LABELS[g.method] ?? g.method)}</td>
                                            <td className="py-2 text-end font-medium">{money(g.amount)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
