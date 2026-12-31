import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { router } from '@inertiajs/react';
import { AlertCircle } from 'lucide-react';
import { useState } from 'react';

export interface EmailBounce {
    reason: string | null;
    created_at: string;
}

/** Tells the office that a member's address bounced, and lets them turn it on again. */
export default function BounceNote({ bounce, url }: Readonly<{ bounce: EmailBounce; url: string }>) {
    const { t, locale } = useTranslation();
    const [clearing, setClearing] = useState(false);

    const clear = () => {
        if (confirm(t('Send emails to this address again? If your mail provider also lists it as bounced, remove it there first.'))) {
            router.delete(url, { preserveScroll: true, onStart: () => setClearing(true), onFinish: () => setClearing(false) });
        }
    };

    return (
        <div className="mt-2 space-y-2 rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200">
            <p className="flex items-center gap-2 font-medium">
                <AlertCircle className="h-4 w-4 shrink-0" />
                {t('This address bounced on :date, so emails to it are skipped.', { date: new Date(bounce.created_at).toLocaleDateString(locale) })}
            </p>
            {bounce.reason && (
                <p dir="ltr" className="break-words">
                    {bounce.reason}
                </p>
            )}
            <p>{t('Enter a new address for this member, or turn this one on again if it works now.')}</p>
            <Button type="button" variant="outline" size="sm" disabled={clearing} onClick={clear}>
                {t('Email this address again')}
            </Button>
        </div>
    );
}
