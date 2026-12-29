import { type Campaign } from '@/components/purim-baskets/types';
import { Badge } from '@/components/ui/badge';
import { useTranslation } from '@/hooks/use-translation';

/** Where a campaign stands, for the office. */
export default function CampaignStatus({ campaign }: Readonly<{ campaign: Campaign & { is_open: boolean } }>) {
    const { t } = useTranslation();

    if (campaign.is_closed) return <Badge variant="secondary">{t('Closed and invoiced')}</Badge>;
    if (campaign.takes_orders) return <Badge>{t('Open to members')}</Badge>;
    return <Badge variant="outline">{campaign.is_open ? t('Ordering has ended') : t('Not open yet')}</Badge>;
}
