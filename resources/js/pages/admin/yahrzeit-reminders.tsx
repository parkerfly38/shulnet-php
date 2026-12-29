import { Head, Link, useForm } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import FlashMessages from '@/components/seating/flash-messages';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';
import { type BreadcrumbItem } from '@/types';

interface Upcoming {
    key: string;
    send_on: string;
    observed_on: string;
    hebrew_date: string;
    yahrzeit_id: number;
    name: string;
    member: string;
    email: string | null;
    devices: number;
    phone: string | null;
}

interface Recent {
    id: number;
    name: string;
    member: string;
    status: 'sending' | 'sent' | 'failed';
    sent_by: string | null;
    error: string | null;
    at: string;
}

interface Props {
    settings: { enabled: boolean; first: number | null; second: number | null; channels: string[] };
    templateId: number | null;
    emailReady: boolean;
    pushReady: boolean;
    textReady: boolean;
    undated: number;
    previewDays: number;
    upcoming: Upcoming[];
    recent: Recent[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Yahrzeits', href: '/admin/yahrzeits' },
    { title: 'Yahrzeit Reminders', href: '/admin/yahrzeit-reminders' },
];
const link = 'text-blue-600 hover:underline dark:text-blue-400';
const notice =
    'rounded border border-yellow-300 bg-yellow-50 px-4 py-3 text-yellow-900 dark:border-yellow-900 dark:bg-yellow-900/20 dark:text-yellow-300';

/** A plain date, without letting the browser's time zone move it. */
const formatDay = (date: string) => new Date(`${date}T00:00:00`).toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });

export default function YahrzeitReminders({ settings, templateId, emailReady, pushReady, textReady, undated, previewDays, upcoming, recent }: Readonly<Props>) {
    const { t } = useTranslation();
    const { data, setData, put, processing, errors } = useForm({
        enabled: settings.enabled,
        first: String(settings.first ?? ''),
        second: String(settings.second ?? ''),
        channels: settings.channels,
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        put('/admin/yahrzeit-reminders', { preserveScroll: true });
    };

    const channelLabels: Record<string, string> = { email: t('Email'), push: t('Push notification'), text: t('Text message') };

    const sentTo = (row: Upcoming) =>
        [row.email, row.devices > 0 && t('Push notification'), row.phone && t('Text message')].filter(Boolean).join(' · ') || t('No email address, device or phone, will be skipped');

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Yahrzeit Reminders')} />
            <div className="max-w-5xl space-y-6 p-4">
                <div>
                    <h1 className="text-2xl font-bold">{t('Yahrzeit Reminders')}</h1>
                    <p className="text-muted-foreground">{t('Remind mourners automatically before each yahrzeit. Each mourner gets each reminder once a year.')}</p>
                </div>
                <FlashMessages />
                {!emailReady && settings.channels.includes('email') && (
                    <p className={notice}>{t('Email Settings are not filled in, so reminders may not reach anyone.')}</p>
                )}

                <form onSubmit={submit}>
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Schedule')}</CardTitle>
                            <CardDescription>
                                {t('Reminders are sent once a day. Ones you send by hand from the Yahrzeits page are separate and do not replace these.')}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-5">
                            <div className="flex items-center gap-2">
                                <Checkbox id="enabled" checked={data.enabled} onCheckedChange={(checked) => setData('enabled', checked === true)} />
                                <Label htmlFor="enabled">{t('Send yahrzeit reminders')}</Label>
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="first">{t('First reminder (days before)')}</Label>
                                    <Input id="first" type="number" min="1" max="60" required className="w-28" value={data.first} onChange={(e) => setData('first', e.target.value)} />
                                    {errors.first && <p className="text-sm text-destructive">{errors.first}</p>}
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="second">{t('Second reminder (days before, optional)')}</Label>
                                    <Input id="second" type="number" min="1" max="59" className="w-28" value={data.second} onChange={(e) => setData('second', e.target.value)} />
                                    {errors.second && <p className="text-sm text-destructive">{errors.second}</p>}
                                </div>
                            </div>

                            <fieldset className="space-y-3">
                                <legend className="mb-2 text-sm font-medium">{t('Send by')}</legend>
                                {['email', 'push', 'text'].map((channel) => (
                                    <div key={channel} className="flex items-center gap-2">
                                        <Checkbox
                                            id={`channel-${channel}`}
                                            checked={data.channels.includes(channel)}
                                            onCheckedChange={(checked) =>
                                                setData('channels', checked === true ? [...data.channels, channel] : data.channels.filter((c) => c !== channel))
                                            }
                                        />
                                        <Label htmlFor={`channel-${channel}`} className="font-normal">
                                            {channelLabels[channel]}
                                        </Label>
                                    </div>
                                ))}
                                {!pushReady && <p className="text-xs text-muted-foreground">{t('Push notifications need Firebase, which is not set up on this server.')}</p>}
                                <p className="text-xs text-muted-foreground">
                                    {textReady ? t('Texts go only to mourners who agreed to them.') : t('Text messages are not set up.')}
                                </p>
                                {errors.channels && <p className="text-sm text-destructive">{errors.channels}</p>}
                            </fieldset>

                            <p className="text-sm text-muted-foreground">
                                {t('The email is the "Yahrzeit Reminder Letter" template. Changing it needs the Settings permission.')}{' '}
                                {templateId && (
                                    <Link href={`/admin/pdf-templates/${templateId}/edit`} className={link}>
                                        {t('Edit the message')}
                                    </Link>
                                )}
                            </p>

                            <Button type="submit" disabled={processing}>
                                {t('Save Settings')}
                            </Button>
                        </CardContent>
                    </Card>
                </form>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Upcoming reminders')}</CardTitle>
                        <CardDescription>{t('What will go out in the next :days days, using the saved settings.', { days: previewDays })}</CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {!settings.enabled && <p className={notice}>{t('Reminders are turned off, so none of these will be sent.')}</p>}
                        {undated > 0 && <p className={notice}>{t('Yahrzeits with no usable Hebrew date, which get no reminders: :count', { count: undated })}</p>}
                        {upcoming.length === 0 ? (
                            <p className="text-sm text-muted-foreground">{t('No reminders are coming up.')}</p>
                        ) : (
                            <div className="max-h-[32rem] overflow-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b text-start">
                                            {[t('Send on'), t('Mourner'), t('Yahrzeit of'), t('Observed'), t('Send to')].map((heading) => (
                                                <th key={heading} className="px-2 py-2 text-start font-medium">
                                                    {heading}
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {upcoming.map((row) => (
                                            <tr key={row.key} className="border-b align-top last:border-0">
                                                <td className="px-2 py-2 whitespace-nowrap">{formatDay(row.send_on)}</td>
                                                <td className="px-2 py-2">{row.member}</td>
                                                <td className="px-2 py-2">
                                                    <Link href={`/admin/yahrzeits/${row.yahrzeit_id}`} className={link}>
                                                        {row.name}
                                                    </Link>
                                                </td>
                                                <td className="px-2 py-2 whitespace-nowrap">
                                                    {formatDay(row.observed_on)}
                                                    <div className="text-xs text-muted-foreground">{row.hebrew_date}</div>
                                                </td>
                                                <td className="px-2 py-2 break-words">{sentTo(row)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Recently sent')}</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3 text-sm">
                        {recent.length === 0 && <p className="text-muted-foreground">{t('No reminders have been sent.')}</p>}
                        {recent.map((r) => (
                            <div key={r.id} className="space-y-1 rounded-lg border p-3">
                                <div className="flex items-start justify-between gap-2">
                                    <p className="font-medium">
                                        {r.member} · {r.name}
                                    </p>
                                    {r.status === 'sent' && <Badge variant="secondary">{t('Sent')}</Badge>}
                                    {r.status === 'failed' && <Badge variant="destructive">{t('Failed')}</Badge>}
                                    {r.status === 'sending' && <Badge variant="outline">{t('Sending')}</Badge>}
                                </div>
                                <p className="text-xs text-muted-foreground">
                                    {[new Date(r.at).toLocaleString(), ...(r.sent_by?.split(',') ?? []).map((c) => channelLabels[c])].join(' · ')}
                                </p>
                                {r.error && <p className="text-xs break-words text-red-600 dark:text-red-400">{r.error}</p>}
                            </div>
                        ))}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
