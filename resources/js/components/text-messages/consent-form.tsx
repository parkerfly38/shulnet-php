import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';
import { Link, useForm } from '@inertiajs/react';
import { type FormEvent, type ReactNode } from 'react';

export interface TextConsent {
    opted_in: boolean;
    phone: string;
    /** The phone texted STOP, so only a START from it can turn texts back on. */
    stopped: boolean;
    source: 'member' | 'office' | 'text' | null;
    changed_at: string | null;
}

interface Props {
    consent: TextConsent;
    url: string;
    /** Worded for the office, answering on a member's behalf. */
    office?: boolean;
    /** The member's texts in the log, for staff who can open it. */
    logUrl?: string;
}

const SOURCES = { member: 'Chosen by the member', office: 'Entered by the office', text: 'Changed by text message' };

export default function ConsentForm({ consent, url, office = false, logUrl }: Readonly<Props>) {
    const { t, locale } = useTranslation();
    const { data, setData, put, processing, errors, recentlySuccessful } = useForm({ opted_in: consent.opted_in, phone: consent.phone });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        put(url, { preserveScroll: true });
    };

    let note: ReactNode = null;
    if (consent.stopped) {
        note = office
            ? t('This phone texted STOP. The member must text START from it to get texts again.')
            : t('You texted STOP from this phone. Text START from it to get texts again.');
    } else if (consent.source && consent.changed_at) {
        note = `${t(SOURCES[consent.source])} · ${new Date(consent.changed_at).toLocaleDateString(locale)}`;
    }

    return (
        <form onSubmit={submit}>
            <Card>
                <CardHeader>
                    <CardTitle>{t('Text messages')}</CardTitle>
                    <CardDescription>
                        {office
                            ? t('Turn this on only if the member told you they want texts.')
                            : t('Short-notice news from the synagogue, and reminders about yahrzeits, honors and invoices. Message and data rates may apply. Reply STOP at any time to stop.')}
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    <div className="flex items-center gap-2">
                        <Checkbox id="text-opted-in" checked={data.opted_in} onCheckedChange={(on) => setData('opted_in', on === true)} />
                        <Label htmlFor="text-opted-in">{office ? t('The member agreed to get texts') : t('Send me text messages')}</Label>
                    </div>
                    {data.opted_in && (
                        <div className="space-y-2">
                            <Label htmlFor="text-phone">{t('Mobile number')}</Label>
                            <Input id="text-phone" type="tel" dir="ltr" required maxLength={30} value={data.phone} onChange={(e) => setData('phone', e.target.value)} />
                        </div>
                    )}
                    {errors.phone && <p className="text-sm text-destructive">{errors.phone}</p>}
                    {note && <p className="text-sm text-muted-foreground">{note}</p>}
                    <div className="flex flex-wrap items-center gap-3">
                        <Button type="submit" disabled={processing}>
                            {t('Save')}
                        </Button>
                        <span role="status" className="text-sm text-muted-foreground">
                            {recentlySuccessful && t('Saved')}
                        </span>
                        {logUrl && (
                            <Link href={logUrl} className="text-sm text-blue-600 hover:underline dark:text-blue-400">
                                {t('Texts sent to this member')}
                            </Link>
                        )}
                    </div>
                </CardContent>
            </Card>
        </form>
    );
}
