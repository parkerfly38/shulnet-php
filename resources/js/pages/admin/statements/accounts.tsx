import { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import FlashMessages from '@/components/seating/flash-messages';
import { PeriodFields } from '@/components/statements/period';
import { StatementList, type StatementRow, StatementTabs } from '@/components/statements/statement-list';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import { type BreadcrumbItem } from '@/types';

interface Row extends StatementRow {
    opening: number;
    charges: number;
    payments: number;
    closing: number;
    overdue: number;
}

interface Props {
    filters: { from: string; to: string; show: string; tier: number | null };
    today: string;
    tiers: { id: number; name: string }[];
    rows: Row[];
}

// Select items can't have an empty value.
const ANY_TIER = 'any';

export default function AccountStatements({ filters, today, tiers, rows }: Readonly<Props>) {
    const { t } = useTranslation();
    const [form, setForm] = useState({ from: filters.from, to: filters.to, show: filters.show, tier: filters.tier ? String(filters.tier) : ANY_TIER });
    const breadcrumbs: BreadcrumbItem[] = [{ title: 'Statements', href: '/admin/statements' }];

    const clean = (f: typeof form): Record<string, string> => ({ from: f.from, to: f.to, show: f.show, ...(f.tier === ANY_TIER ? {} : { tier: f.tier }) });
    // Print and email use the filters the list was loaded with, not half-made changes.
    const loaded = clean({ from: filters.from, to: filters.to, show: filters.show, tier: filters.tier ? String(filters.tier) : ANY_TIER });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Account Statements')} />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">{t('Statements')}</h1>
                    <p className="mt-1 text-muted-foreground">{t("Each member's charges, payments and balance over a period. Draft invoices are left out.")}</p>
                </div>
                <StatementTabs current="accounts" />
                <FlashMessages />

                <form
                    className="flex flex-wrap items-end gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.get('/admin/statements', clean(form), { preserveState: true });
                    }}
                >
                    <PeriodFields period={form} today={today} onChange={(p) => setForm({ ...form, from: p.from, to: p.to })} />
                    <div className="w-52 space-y-1">
                        <Label htmlFor="statement-show">{t('Show')}</Label>
                        <Select value={form.show} onValueChange={(show) => setForm({ ...form, show })}>
                            <SelectTrigger id="statement-show">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="activity">{t('With activity or a balance')}</SelectItem>
                                <SelectItem value="balance">{t('Owing money')}</SelectItem>
                                <SelectItem value="overdue">{t('Past due')}</SelectItem>
                                <SelectItem value="all">{t('Everyone ever invoiced')}</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="w-52 space-y-1">
                        <Label htmlFor="statement-tier">{t('Membership tier')}</Label>
                        <Select value={form.tier} onValueChange={(tier) => setForm({ ...form, tier })}>
                            <SelectTrigger id="statement-tier">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ANY_TIER}>{t('Any')}</SelectItem>
                                {tiers.map((tier) => (
                                    <SelectItem key={tier.id} value={String(tier.id)}>
                                        {tier.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <Button type="submit" variant="secondary">
                        {t('Update list')}
                    </Button>
                </form>

                <StatementList
                    rows={rows}
                    url="/admin/statements"
                    params={loaded}
                    empty={t('Nobody matches these filters.')}
                    columns={[
                        { title: t('Opening balance'), amount: (r) => r.opening },
                        { title: t('Charges'), amount: (r) => r.charges },
                        { title: t('Payments'), amount: (r) => r.payments },
                        { title: t('Closing balance'), amount: (r) => r.closing },
                        { title: t('Past due'), amount: (r) => r.overdue },
                    ]}
                />
            </div>
        </AppLayout>
    );
}
