import { useState } from 'react';
import { Head } from '@inertiajs/react';
import { Download } from 'lucide-react';
import AppLayout from '@/layouts/app-layout';
import { useMoney } from '@/components/fundraising/shared';
import { type Period, PeriodFields } from '@/components/statements/period';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import { type BreadcrumbItem } from '@/types';

interface Props {
    today: string;
    balance: number;
    taxYears: { year: number; given: number; deductible: number }[];
}

export default function MemberStatements({ today, balance, taxYears }: Readonly<Props>) {
    const { t } = useTranslation();
    const money = useMoney();
    const [period, setPeriod] = useState<Period>({ from: `${today.slice(0, 4)}-01-01`, to: today });
    const breadcrumbs: BreadcrumbItem[] = [{ title: 'My Statements', href: '/member/statements' }];
    const valid = period.from !== '' && period.to !== '' && period.from <= period.to;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('My Statements')} />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <h1 className="text-3xl font-bold tracking-tight">{t('My Statements')}</h1>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Account Statement')}</CardTitle>
                        <CardDescription>
                            {t('Your charges, payments and balance over a period. Your balance today is :amount.', { amount: money(balance) })}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-wrap items-end gap-3">
                        <PeriodFields period={period} today={today} onChange={setPeriod} />
                        <Button disabled={!valid} onClick={() => window.location.assign(`/member/statements/account?${new URLSearchParams({ ...period })}`)}>
                            <Download className="me-2 h-4 w-4" />
                            {t('Download PDF')}
                        </Button>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Tax Statements')}</CardTitle>
                        <CardDescription>{t('Your contributions for each finished year.')}</CardDescription>
                    </CardHeader>
                    <CardContent>
                        {taxYears.length === 0 && <p className="text-sm text-muted-foreground">{t('There are no contributions to report for past years.')}</p>}
                        <ul className="divide-y">
                            {taxYears.map((y) => (
                                <li key={y.year} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                    <div>
                                        <div className="font-medium">{y.year}</div>
                                        <div className="text-sm text-muted-foreground">
                                            {t('Contributions :given, deductible :deductible', { given: money(y.given), deductible: money(y.deductible) })}
                                        </div>
                                    </div>
                                    <Button variant="outline" size="sm" asChild>
                                        <a href={`/member/statements/tax/${y.year}`} aria-label={t('Download the :year tax statement', { year: y.year })}>
                                            <Download className="me-2 h-4 w-4" />
                                            {t('Download PDF')}
                                        </a>
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
