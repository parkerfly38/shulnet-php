import CampaignStatus from '@/components/purim-baskets/campaign-status';
import { type Campaign, formatDay } from '@/components/purim-baskets/types';
import FlashMessages from '@/components/seating/flash-messages';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { Gift, Plus } from 'lucide-react';

interface Props {
    campaigns: (Campaign & { is_open: boolean; orders_count: number })[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Purim Baskets', href: '/admin/purim-baskets' },
];

export default function PurimBasketsIndex({ campaigns }: Readonly<Props>) {
    const { t, locale } = useTranslation();

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Purim Baskets')} />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">{t('Purim Baskets')}</h1>
                        <p className="mt-1 text-muted-foreground">{t('Members send shalach manot to each other, and the office prints the labels and cards.')}</p>
                    </div>
                    <Button asChild><Link href="/admin/purim-baskets/create"><Plus className="me-2 h-4 w-4" />{t('New Campaign')}</Link></Button>
                </div>
                <FlashMessages />

                {campaigns.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 rounded-xl border border-dashed p-12 text-center">
                        <Gift className="h-10 w-10 text-muted-foreground" />
                        <p className="text-muted-foreground">{t('No basket campaigns yet.')}</p>
                    </div>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {campaigns.map((campaign) => (
                            <Link key={campaign.id} href={`/admin/purim-baskets/${campaign.id}`} className="block rounded-xl border bg-card p-5 shadow-sm transition hover:border-blue-400 hover:shadow">
                                <div className="flex items-start justify-between gap-2">
                                    <h2 className="text-lg font-semibold">{campaign.name}</h2>
                                    <CampaignStatus campaign={campaign} />
                                </div>
                                <p className="mt-2 text-sm text-muted-foreground">{t('Order by :date', { date: formatDay(campaign.closes_on, locale) })}</p>
                                <p className="mt-1 text-sm text-muted-foreground">{t('Orders: :count', { count: campaign.orders_count })}</p>
                            </Link>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
