import { Badge } from '@/components/ui/badge';
import { useTranslation } from '@/hooks/use-translation';
import { Invoice } from '@/types';

/** Flags an unpaid invoice that autopay could not collect. Shows nothing for any other invoice. */
export function AutopayBadge({ invoice, showReason = false }: { invoice: Invoice; showReason?: boolean }) {
    const { t } = useTranslation();
    const charge = invoice.autopay_charge;

    if (!charge || ['paid', 'cancelled'].includes(invoice.status) || !['failed', 'retrying'].includes(charge.status)) return null;

    return (
        <div className={showReason ? 'flex max-w-xs flex-col items-end gap-1 text-end' : 'mt-1'}>
            {charge.status === 'failed' ? (
                <Badge className="bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400">{t('Autopay failed')}</Badge>
            ) : (
                <Badge className="bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400">{t('Autopay retrying')}</Badge>
            )}
            {showReason && charge.last_error && <p className="text-xs text-muted-foreground">{charge.last_error}</p>}
        </div>
    );
}
