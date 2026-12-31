import { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { useTranslation } from '@/hooks/use-translation';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import FlashMessages from '@/components/seating/flash-messages';
import { useMoney } from '@/components/fundraising/shared';
import { Mail, Printer } from 'lucide-react';
import { type BreadcrumbItem, type SharedData } from '@/types';

interface Giver {
    key: string;
    name: string;
    email: string | null;
    gift_count: number;
    total: number;
    deductible: number;
}

export default function TaxReceipts({ year, years, givers }: { year: number; years: number[]; givers: Giver[] }) {
    const { t } = useTranslation();
    const money = useMoney();
    const { auth } = usePage<SharedData>().props;
    const [selected, setSelected] = useState<string[]>([]);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Fundraising', href: '/admin/fundraising' },
        { title: 'Year-End Tax Receipts', href: '/admin/fundraising/tax-receipts' },
    ];

    const keysParam = () => {
        const q = new URLSearchParams({ year: String(year) });
        selected.forEach((k) => q.append('keys[]', k));
        return q.toString();
    };

    const withEmail = givers.filter((g) => g.email && (selected.length === 0 || selected.includes(g.key))).length;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Year-End Tax Receipts')} />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">{t('Year-End Tax Receipts')}</h1>
                        <p className="mt-1 text-muted-foreground">{t('One statement per donor listing every gift received in the year, across all campaigns.')}</p>
                    </div>
                    <div className="w-40">
                        <Select value={String(year)} onValueChange={(v) => router.get('/admin/fundraising/tax-receipts', { year: v })}>
                            <SelectTrigger aria-label={t('Year')}>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {years.map((y) => (
                                    <SelectItem key={y} value={String(y)}>
                                        {y}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <FlashMessages />

                <p className="rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900 dark:border-blue-900 dark:bg-blue-950 dark:text-blue-100">
                    {t('These receipts cover campaign gifts only. Tax statements also include donations paid by invoice, so send one or the other, not both.')}{' '}
                    {auth.user?.permissions?.includes('finance') && (
                        <Link href={`/admin/statements/taxes?year=${year}`} className="font-medium underline">
                            {t('Go to tax statements')}
                        </Link>
                    )}
                </p>

                <Card>
                    <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-2">
                        <div>
                            <CardTitle>{t(givers.length === 1 ? ':count donor in :year' : ':count donors in :year', { count: givers.length, year })}</CardTitle>
                            <CardDescription>
                                {t('Total received :amount.', { amount: money(givers.reduce((s, g) => s + g.total, 0)) })}{' '}
                                {selected.length ? t(':count selected.', { count: selected.length }) : t('None selected means everyone.')}
                            </CardDescription>
                        </div>
                        <div className="flex gap-2">
                            <Button variant="outline" disabled={givers.length === 0} onClick={() => window.open(`/admin/fundraising/tax-receipts/print?${keysParam()}`, '_blank')}>
                                <Printer className="me-2 h-4 w-4" />
                                {t('Print')}
                            </Button>
                            <Button
                                disabled={withEmail === 0}
                                onClick={() => {
                                    if (window.confirm(t(withEmail === 1 ? 'Email :count statement now?' : 'Email :count statements now?', { count: withEmail }))) {
                                        router.post('/admin/fundraising/tax-receipts/email', { year, keys: selected.length ? selected : null }, { preserveScroll: true });
                                    }
                                }}
                            >
                                <Mail className="me-2 h-4 w-4" />
                                {t('Email :count', { count: withEmail })}
                            </Button>
                        </div>
                    </CardHeader>
                    <CardContent className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b text-muted-foreground">
                                    <th className="w-8 px-2 py-2">
                                        <Checkbox
                                            checked={givers.length > 0 && selected.length === givers.length}
                                            onCheckedChange={(c) => setSelected(c === true ? givers.map((g) => g.key) : [])}
                                            aria-label={t('Select all')}
                                        />
                                    </th>
                                    <th className="px-2 py-2 text-start font-medium">{t('Donor')}</th>
                                    <th className="px-2 py-2 text-end font-medium">{t('Gifts')}</th>
                                    <th className="px-2 py-2 text-end font-medium">{t('Total')}</th>
                                    <th className="px-2 py-2 text-end font-medium">{t('Deductible')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {givers.length === 0 && (
                                    <tr>
                                        <td colSpan={5} className="py-8 text-center text-muted-foreground">
                                            {t('No gifts were recorded in :year.', { year })}
                                        </td>
                                    </tr>
                                )}
                                {givers.map((g) => (
                                    <tr key={g.key} className="border-b last:border-0">
                                        <td className="px-2 py-2">
                                            <Checkbox
                                                checked={selected.includes(g.key)}
                                                onCheckedChange={() => setSelected(selected.includes(g.key) ? selected.filter((k) => k !== g.key) : [...selected, g.key])}
                                                aria-label={t('Select :name', { name: g.name })}
                                            />
                                        </td>
                                        <td className="px-2 py-2">
                                            <div className="font-medium">{g.name}</div>
                                            <div className="text-xs text-muted-foreground">{g.email ?? t('No email: print instead')}</div>
                                        </td>
                                        <td className="px-2 py-2 text-end">{g.gift_count}</td>
                                        <td className="px-2 py-2 text-end">{money(g.total)}</td>
                                        <td className="px-2 py-2 text-end">{money(g.deductible)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
