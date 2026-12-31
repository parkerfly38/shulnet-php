import { Head, Link } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { useTranslation } from '@/hooks/use-translation';
import { Button } from '@/components/ui/button';
import FlashMessages from '@/components/seating/flash-messages';
import { ProgressBar, StatCard, StatusBadge, useMoney } from '@/components/fundraising/shared';
import { FileText, HandHeart, Plus, Users } from 'lucide-react';
import { type BreadcrumbItem } from '@/types';

interface CampaignRow {
    id: number;
    name: string;
    status: string;
    goal_amount: number;
    raised: number;
    pledges_count: number;
    starts_on: string | null;
    ends_on: string | null;
    is_public: boolean;
}

interface Props {
    campaigns: CampaignRow[];
    totals: { active: number; raised_this_year: number; outstanding: number };
}

export default function FundraisingIndex({ campaigns, totals }: Props) {
    const { t } = useTranslation();
    const money = useMoney();
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Dashboard', href: '/dashboard' },
        { title: 'Fundraising', href: '/admin/fundraising' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Fundraising')} />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">{t('Fundraising')}</h1>
                        <p className="mt-1 text-muted-foreground">{t('Appeals and campaigns: pledges, gifts, donor letters and tax receipts')}</p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Link href="/admin/fundraising/donors">
                            <Button variant="outline">
                                <Users className="me-2 h-4 w-4" />
                                {t('Non-member Donors')}
                            </Button>
                        </Link>
                        <Link href="/admin/fundraising/tax-receipts">
                            <Button variant="outline">
                                <FileText className="me-2 h-4 w-4" />
                                {t('Year-End Tax Receipts')}
                            </Button>
                        </Link>
                        <Link href="/admin/fundraising/create">
                            <Button>
                                <Plus className="me-2 h-4 w-4" />
                                {t('New Campaign')}
                            </Button>
                        </Link>
                    </div>
                </div>

                <FlashMessages />

                <div className="grid gap-4 md:grid-cols-3">
                    <StatCard label={t('Active campaigns')} value={String(totals.active)} />
                    <StatCard label={t('Received this year')} value={money(totals.raised_this_year)} hint={t('All campaigns, all methods')} />
                    <StatCard label={t('Pledges still owed')} value={money(totals.outstanding)} />
                </div>

                {campaigns.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 rounded-xl border border-dashed p-12 text-center">
                        <HandHeart className="h-10 w-10 text-muted-foreground" />
                        <p className="text-muted-foreground">{t('No campaigns yet. Start one for your next appeal.')}</p>
                        <Link href="/admin/fundraising/create">
                            <Button>{t('New Campaign')}</Button>
                        </Link>
                    </div>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {campaigns.map((c) => {
                            const percent = c.goal_amount > 0 ? Math.round((c.raised / c.goal_amount) * 100) : null;
                            return (
                                <Link key={c.id} href={`/admin/fundraising/${c.id}`} className="block rounded-xl border bg-card p-5 shadow-sm transition hover:border-blue-400 hover:shadow">
                                    <div className="flex items-start justify-between gap-2">
                                        <h2 className="text-lg font-semibold">{c.name}</h2>
                                        <StatusBadge status={c.status} />
                                    </div>
                                    <div className="mt-1 text-xs text-muted-foreground">
                                        {[c.starts_on, c.ends_on].filter(Boolean).join(' – ') || t('No dates set')}
                                        {c.is_public ? ` · ${t('Public page on')}` : ''}
                                    </div>
                                    <div className="mt-4 flex items-baseline justify-between">
                                        <span className="text-2xl font-bold text-blue-700 dark:text-blue-400">{money(c.raised)}</span>
                                        {c.goal_amount > 0 && <span className="text-sm text-muted-foreground">{t('of :goal', { goal: money(c.goal_amount) })}</span>}
                                    </div>
                                    {c.goal_amount > 0 && <ProgressBar className="mt-2" value={c.raised} goal={c.goal_amount} />}
                                    <div className="mt-2 flex justify-between text-xs text-muted-foreground">
                                        <span>{t(c.pledges_count === 1 ? ':count pledge' : ':count pledges', { count: c.pledges_count })}</span>
                                        {percent !== null && <span>{t(':percent% received', { percent })}</span>}
                                    </div>
                                </Link>
                            );
                        })}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
