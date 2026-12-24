import { parseLocal } from '@/components/calendar/format';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import { useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';
import { clock, weekdayName } from './rules';

export interface ScheduleSettings {
    calendar_id: number | null;
    week_starts: number;
    email_enabled: boolean;
    email_day: number;
    email_hour: number;
}

export interface EmailStatus {
    timezone: string;
    next_at: string;
    next_week: string;
    recipients: number;
    unsubscribed: number;
    last: { week: string; sent: number; failed: number } | null;
}

interface Props {
    settings: ScheduleSettings;
    calendars: { id: number; name: string }[];
    email: EmailStatus;
}

export default function ScheduleSettingsForm({ settings, calendars, email }: Readonly<Props>) {
    const { t, locale } = useTranslation();
    const { data, setData, put, processing, errors } = useForm({
        calendar_id: String(settings.calendar_id ?? ''),
        week_starts: String(settings.week_starts),
        email_enabled: settings.email_enabled,
        email_day: String(settings.email_day),
        email_hour: String(settings.email_hour),
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        put('/admin/service-schedule/settings', { preserveScroll: true });
    };

    const day = (value: string) => new Intl.DateTimeFormat(locale, { weekday: 'long', month: 'long', day: 'numeric' }).format(parseLocal(value));
    const weekdays = [0, 1, 2, 3, 4, 5, 6].map((d) => ({ value: String(d), label: weekdayName(d, locale) }));
    const hours = Array.from({ length: 24 }, (_, hour) => ({ value: String(hour), label: clock(hour, 0, locale) }));

    const picker = (id: 'calendar_id' | 'week_starts' | 'email_day' | 'email_hour', label: string, options: { value: string; label: string }[], help?: string) => (
        <div className="space-y-1">
            <Label htmlFor={id}>{label}</Label>
            <Select value={data[id]} onValueChange={(value) => setData(id, value)}>
                <SelectTrigger id={id}>
                    <SelectValue placeholder={t('Choose')} />
                </SelectTrigger>
                <SelectContent>
                    {options.map((option) => (
                        <SelectItem key={option.value} value={option.value}>
                            {option.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            {help && <p className="text-xs text-muted-foreground">{help}</p>}
            {errors[id] && <p className="text-sm text-destructive">{errors[id]}</p>}
        </div>
    );

    return (
        <form onSubmit={submit}>
            <Card>
                <CardHeader>
                    <CardTitle>{t('Calendar and weekly email')}</CardTitle>
                    <CardDescription>{t('Members get one email per address, with a link to unsubscribe.')}</CardDescription>
                </CardHeader>
                <CardContent className="space-y-5">
                    <div className="grid gap-4 sm:grid-cols-2">
                        {picker(
                            'calendar_id',
                            t('Calendar'),
                            calendars.map((c) => ({ value: String(c.id), label: c.name })),
                            t('Use one just for services. Every listed event on it appears in the weekly email and sheet.'),
                        )}
                        {picker('week_starts', t('The week starts on'), weekdays)}
                    </div>

                    <label className="flex items-center gap-2 text-sm font-medium">
                        <Checkbox checked={data.email_enabled} onCheckedChange={(on) => setData('email_enabled', on === true)} />
                        {t('Email the schedule to members every week')}
                    </label>
                    <div className="grid gap-4 sm:grid-cols-2">
                        {picker('email_day', t('Send on'), weekdays)}
                        {picker('email_hour', t('Send at'), hours, t('Time zone: :timezone', { timezone: email.timezone }))}
                    </div>

                    <div className="space-y-1 text-sm text-muted-foreground">
                        {settings.email_enabled ? (
                            <p>
                                {t('Next email: :date, for the week from :week.', { date: day(email.next_at.replace(' ', 'T')), week: day(email.next_week) })}{' '}
                                {t('Addresses: :count. Unsubscribed: :unsubscribed.', { count: email.recipients, unsubscribed: email.unsubscribed })}
                            </p>
                        ) : (
                            <p>{t('The weekly email is turned off.')}</p>
                        )}
                        {email.last && (
                            <p>
                                {t('Last emailed: the week from :week. Sent: :sent. Failed: :failed.', {
                                    week: day(email.last.week),
                                    sent: email.last.sent,
                                    failed: email.last.failed,
                                })}
                            </p>
                        )}
                    </div>

                    <Button type="submit" disabled={processing}>
                        {t('Save Settings')}
                    </Button>
                </CardContent>
            </Card>
        </form>
    );
}
