import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import { type Invoice } from '@/types';
import { BellRing } from 'lucide-react';

/** When a reminder goes out, from its days after the due date (negative is before). */
export function useStepLabel() {
    const { t } = useTranslation();

    return (days: number) => {
        if (days === 0) return t('On the due date');
        return days < 0 ? t('Days before due date: :days', { days: -days }) : t('Days after due date: :days', { days });
    };
}

/** The reminders sent about an invoice. */
export function ReminderHistory({ invoice }: Readonly<{ invoice: Invoice }>) {
    const { t } = useTranslation();
    const stepLabel = useStepLabel();
    const reminders = invoice.reminders ?? [];

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center">
                    <BellRing className="me-2 h-5 w-5" />
                    {t('Reminders')}
                </CardTitle>
            </CardHeader>
            <CardContent className="space-y-3 text-sm">
                {invoice.member?.no_invoice_reminders && <p className="text-muted-foreground">{t('This member is set to get no invoice reminders.')}</p>}
                {reminders.length === 0 && <p className="text-muted-foreground">{t('No reminders have been sent.')}</p>}
                {reminders.map((r) => (
                    <div key={r.id} className="space-y-1 rounded-lg border p-3">
                        <div className="flex items-start justify-between gap-2">
                            <p className="font-medium">{stepLabel(r.days_from_due)}</p>
                            {r.status === 'sent' && <Badge variant="secondary">{t('Sent')}</Badge>}
                            {r.status === 'failed' && <Badge variant="destructive">{t('Failed')}</Badge>}
                            {r.status === 'sending' && <Badge variant="outline">{t('Sending')}</Badge>}
                        </div>
                        <p className="text-xs break-words text-muted-foreground">
                            {[new Date(r.sent_at ?? r.updated_at).toLocaleString(), r.email, r.phone].filter(Boolean).join(' · ')}
                        </p>
                        {r.error && <p className="text-xs break-words text-red-600 dark:text-red-400">{r.error}</p>}
                    </div>
                ))}
            </CardContent>
        </Card>
    );
}
