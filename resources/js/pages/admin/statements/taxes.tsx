import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import FlashMessages from '@/components/seating/flash-messages';
import { StatementList, type StatementRow, StatementTabs } from '@/components/statements/statement-list';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import { type BreadcrumbItem } from '@/types';

interface Row extends StatementRow {
    given: number;
    benefit: number;
    deductible: number;
    other: number;
}

interface Props {
    year: number;
    years: number[];
    yearOver: boolean;
    rules: { accounts: string[]; dues: boolean };
    rows: Row[];
}

export default function TaxStatements({ year, years, yearOver, rules, rows }: Readonly<Props>) {
    const { t } = useTranslation();
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Statements', href: '/admin/statements' },
        { title: 'Tax Statements', href: '/admin/statements/taxes' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Tax Statements')} />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">{t('Statements')}</h1>
                        <p className="mt-1 text-muted-foreground">
                            {t('Everything each person gave in the year: campaign gifts, donations and other contributions paid by invoice.')}
                        </p>
                    </div>
                    <div className="w-40">
                        <Select value={String(year)} onValueChange={(v) => router.get('/admin/statements/taxes', { year: v })}>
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
                <StatementTabs current="taxes" />
                <FlashMessages />

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{t('What counts as deductible')}</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-2 text-sm">
                        <p>{t('Campaign gifts, less the value of anything received in return.')}</p>
                        <p>
                            {t('Invoice lines on these accounts:')}{' '}
                            <span className="font-medium">{rules.accounts.length ? rules.accounts.join(', ') : t('none chosen')}</span>.{' '}
                            <Link href="/admin/chart-of-accounts" className="text-blue-700 hover:underline dark:text-blue-400">
                                {t('Change accounts')}
                            </Link>
                        </p>
                        <p>
                            {rules.dues ? t('Membership dues count.') : t('Membership dues do not count.')}{' '}
                            <Link href="/admin/settings/membership-billing" className="text-blue-700 hover:underline dark:text-blue-400">
                                {t('Change dues')}
                            </Link>
                        </p>
                        <p className="text-muted-foreground">{t('Seats and tuition never count. Statements list everything else a person paid in a separate table.')}</p>
                    </CardContent>
                </Card>

                <StatementList
                    // Ticks belong to one year's list.
                    key={year}
                    rows={rows}
                    url="/admin/statements/taxes"
                    params={{ year: String(year) }}
                    empty={t('No contributions were recorded in :year.', { year })}
                    emailWarning={yearOver ? undefined : t(':year is not over yet, so these totals can still change.', { year })}
                    columns={[
                        { title: t('Contributions'), amount: (r) => r.given },
                        { title: t('Value received'), amount: (r) => r.benefit },
                        { title: t('Deductible'), amount: (r) => r.deductible },
                        { title: t('Other payments'), amount: (r) => r.other },
                    ]}
                />
            </div>
        </AppLayout>
    );
}
