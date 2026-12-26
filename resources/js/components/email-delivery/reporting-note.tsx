import { useTranslation } from '@/hooks/use-translation';

/** Says why some statistics are missing or only approximate. */
export default function ReportingNote({ reporting, tracking }: Readonly<{ reporting: boolean; tracking: boolean }>) {
    const { t } = useTranslation();
    let note = t('Opens are approximate: some mail apps block them, and others open every email by themselves.');

    if (!reporting) {
        note = t('Delivered and bounced emails are not counted yet. Set up delivery reports for Mailgun or SendGrid in Email Settings.');
    } else if (!tracking) {
        note = t('Opens and clicks are not tracked. You can turn this on in Email Settings.');
    }

    return <p className="text-sm text-muted-foreground">{note}</p>;
}
