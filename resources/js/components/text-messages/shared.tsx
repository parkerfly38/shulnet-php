import { Badge } from '@/components/ui/badge';
import { useTranslation } from '@/hooks/use-translation';

export type Status = 'queued' | 'sending' | 'sent' | 'delivered' | 'undelivered' | 'failed' | 'skipped' | 'cancelled';

export interface Batch {
    id: number;
    body: string;
    audience: 'members' | 'committee' | 'event' | 'chosen';
    audience_name: string | null;
    created_by_name: string;
    created_at: string;
    total: number;
    waiting: number;
    sent: number;
    delivered: number;
    failed: number;
    not_sent: number;
}

export const PATH = '/admin/text-messages';
export const cell = 'px-3 py-2 text-start align-top';
export const notice =
    'rounded border border-yellow-300 bg-yellow-50 px-4 py-3 text-yellow-900 dark:border-yellow-900 dark:bg-yellow-900/20 dark:text-yellow-300';
export const link = 'text-blue-600 hover:underline dark:text-blue-400';

export const STATUSES: Record<Status, { label: string; variant: 'default' | 'secondary' | 'outline' | 'destructive' }> = {
    queued: { label: 'Waiting', variant: 'outline' },
    sending: { label: 'Sending', variant: 'outline' },
    sent: { label: 'Sent', variant: 'secondary' },
    delivered: { label: 'Delivered', variant: 'default' },
    undelivered: { label: 'Not delivered', variant: 'destructive' },
    failed: { label: 'Failed', variant: 'destructive' },
    skipped: { label: 'Not sent', variant: 'outline' },
    cancelled: { label: 'Cancelled', variant: 'outline' },
};

export function StatusBadge({ status }: Readonly<{ status: Status }>) {
    const { t } = useTranslation();
    return <Badge variant={STATUSES[status].variant}>{t(STATUSES[status].label)}</Badge>;
}

export function useAudienceLabel() {
    const { t } = useTranslation();

    return ({ audience, audience_name: name }: Pick<Batch, 'audience' | 'audience_name'>) => {
        if (audience === 'committee') return `${t('Committee')}: ${name ?? ''}`;
        if (audience === 'event') return `${t('Event')}: ${name ?? ''}`;
        return audience === 'members' ? t('All members') : t('Chosen members');
    };
}

/** "Delivered: 12 · Failed: 1", leaving out the zeros. */
export function useProgress() {
    const { t } = useTranslation();

    return (batch: Batch) =>
        (
            [
                ['Waiting', batch.waiting],
                ['Sent', batch.sent],
                ['Delivered', batch.delivered],
                ['Failed', batch.failed],
                ['Not sent', batch.not_sent],
            ] as const
        )
            .filter(([, count]) => count > 0)
            .map(([label, count]) => `${t(label)}: ${count}`)
            .join(' · ');
}

/** Says when waiting texts will go out. */
export function QuietNotice({ until, timezone }: Readonly<{ until: string | null; timezone: string }>) {
    const { t, locale } = useTranslation();
    if (!until) return null;

    const time = new Date(until).toLocaleTimeString(locale, { hour: 'numeric', minute: '2-digit', timeZone: timezone });
    return <p className={notice}>{t('It is quiet hours. Texts wait until :time.', { time })}</p>;
}

const GSM = /^[A-Za-z0-9 \r\n@£$¥èéùìòÇØøÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ!"#¤%&'()*+,\-./:;<=>?¡ÄÖÑÜ§¿äöñüà^{}\\[~\]|€]*$/;
const GSM_DOUBLE = /[\^{}\\[~\]|€]/g;

/** How many texts a message is billed as. Hebrew, emoji and curly quotes fit fewer characters in each. */
export function segments(text: string) {
    const plain = GSM.test(text);
    const length = plain ? text.length + (text.match(GSM_DOUBLE)?.length ?? 0) : text.length;
    const [single, multi] = plain ? [160, 153] : [70, 67];

    return length <= single ? 1 : Math.ceil(length / multi);
}
