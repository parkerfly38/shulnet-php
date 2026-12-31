/** Counts for one campaign email, from App\Services\EmailDelivery\CampaignStats. */
export interface DeliveryStats {
    sent: number;
    delivered: number;
    bounced: number;
    failed: number;
    skipped: number;
    opened: number;
    clicked: number;
    complained: number;
}

export type StatKey = 'sent' | 'delivered' | 'bounced' | 'opened' | 'clicked';

export const STATS: { key: StatKey; label: string }[] = [
    { key: 'sent', label: 'Sent to' },
    { key: 'delivered', label: 'Delivered' },
    { key: 'bounced', label: 'Bounced' },
    { key: 'opened', label: 'Opened' },
    { key: 'clicked', label: 'Clicked' },
];

/** A dash means nobody counted, which is not the same as none. */
export function formatStat(stats: DeliveryStats | null | undefined, key: StatKey, reporting: boolean, tracking: boolean): string {
    const counted = key === 'sent' || (reporting && (tracking || key === 'delivered' || key === 'bounced'));

    if (!stats || (!counted && stats[key] === 0)) return '—';
    if (key === 'sent' || stats.sent === 0) return String(stats[key]);

    return `${stats[key]} (${Math.round((stats[key] / stats.sent) * 100)}%)`;
}
