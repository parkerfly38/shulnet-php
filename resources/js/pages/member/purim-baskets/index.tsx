import { type Campaign, formatDay } from '@/components/purim-baskets/types';
import FlashMessages from '@/components/seating/flash-messages';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { Gift } from 'lucide-react';

interface Props {
    campaigns: (Campaign & { description: string | null; has_order: boolean })[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'My Dashboard', href: '/member/dashboard' },
    { title: 'Purim Baskets', href: '/member/purim-baskets' },
];

export default function MemberPurimBasketsIndex({ campaigns }: Readonly<Props>) {
    const { t, locale } = useTranslation();

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Purim Baskets')} />
            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">{t('Purim Baskets')}</h1>
                    <p className="mt-1 text-muted-foreground">{t('Send shalach manot to other members.')}</p>
                </div>
                <FlashMessages />

                {campaigns.length === 0 ? (
                    <Card>
                        <CardContent className="flex flex-col items-center gap-3 py-12 text-center">
                            <Gift className="h-10 w-10 text-muted-foreground" />
                            <p className="text-muted-foreground">{t('Basket orders are not open right now.')}</p>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2">
                        {campaigns.map((campaign) => (
                            <Card key={campaign.id}>
                                <CardHeader>
                                    <CardTitle>{campaign.name}</CardTitle>
                                    {campaign.description && <CardDescription className="line-clamp-3 whitespace-pre-line">{campaign.description}</CardDescription>}
                                </CardHeader>
                                <CardContent className="mt-auto flex flex-wrap items-center justify-between gap-2">
                                    <span className="text-sm text-muted-foreground">
                                        {campaign.takes_orders ? t('Order by :date', { date: formatDay(campaign.closes_on, locale) }) : t('Ordering has ended')}
                                    </span>
                                    <Button asChild variant={campaign.has_order ? 'outline' : 'default'}>
                                        <Link href={`/member/purim-baskets/${campaign.id}`}>{campaign.has_order ? t('View my order') : t('Send baskets')}</Link>
                                    </Button>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
