import Field from '@/components/bookings/field';
import { KIND_LABELS, type ResourceKind, weekdayNames, type WeeklyHours } from '@/components/bookings/types';
import { type GlAccount } from '@/components/sign-ups/types';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface Resource {
    id: number;
    name: string;
    kind: ResourceKind;
    description: string | null;
    is_active: boolean;
    weekly_hours: WeeklyHours;
    notice_days: number;
    advance_days: number | null;
    max_hours: number | null;
    buffer_minutes: number;
    allows_overnight: boolean;
    fee: string;
    gl_account_id: number | null;
}

const LIST = '/admin/bookings/resources';
const USUAL_HOURS = { from: '09:00', to: '21:00' };

export default function BookableResourceForm({ resource, glAccounts }: Readonly<{ resource: Resource | null; glAccounts: GlAccount[] }>) {
    const { t, locale } = useTranslation();
    const { data, setData, post, put, processing, errors } = useForm({
        name: resource?.name ?? '',
        kind: resource?.kind ?? ('room' as ResourceKind),
        description: resource?.description ?? '',
        is_active: resource?.is_active ?? true,
        // Copied into an object: every day being open arrives as a list.
        weekly_hours: { ...(resource?.weekly_hours ?? Object.fromEntries([0, 1, 2, 3, 4].map((day) => [day, USUAL_HOURS]))) } as WeeklyHours,
        notice_days: String(resource?.notice_days ?? 0),
        advance_days: String(resource?.advance_days ?? ''),
        max_hours: String(resource?.max_hours ?? ''),
        buffer_minutes: String(resource?.buffer_minutes ?? 0),
        allows_overnight: resource?.allows_overnight ?? false,
        fee: resource?.fee ?? '0',
        gl_account_id: resource?.gl_account_id ?? null,
    });

    const title = resource ? 'Edit room or item' : 'Add a room or item';
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Bookings', href: '/admin/bookings' },
        { title: 'Rooms and Items', href: LIST },
        { title, href: resource ? `${LIST}/${resource.id}/edit` : `${LIST}/create` },
    ];

    const setHours = (day: number, hours: WeeklyHours[number] | null) => {
        const next = { ...data.weekly_hours };
        if (hours) next[day] = hours;
        else delete next[day];
        setData('weekly_hours', next);
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (resource) put(`${LIST}/${resource.id}`);
        else post(LIST);
    };

    const number = (key: 'notice_days' | 'advance_days' | 'max_hours' | 'buffer_minutes', label: string, hint: string, min: number, required: boolean) => (
        <Field id={key} label={label} hint={hint} error={errors[key]}>
            <Input id={key} type="number" min={min} step="1" required={required} className="w-36" value={data[key]} onChange={(e) => setData(key, e.target.value)} />
        </Field>
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t(title)} />
            <form onSubmit={submit} className="max-w-3xl space-y-4 p-4">
                <h1 className="text-3xl font-bold tracking-tight">{t(title)}</h1>

                <Card>
                    <CardContent className="space-y-4 pt-6">
                        <Field id="name" label={t('Name')} error={errors.name}>
                            <Input id="name" required maxLength={255} value={data.name} onChange={(e) => setData('name', e.target.value)} />
                        </Field>
                        <Field id="kind" label={t('Type')} error={errors.kind}>
                            <Select value={data.kind} onValueChange={(kind) => setData('kind', kind as ResourceKind)}>
                                <SelectTrigger id="kind" className="w-48">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {Object.entries(KIND_LABELS).map(([kind, label]) => (
                                        <SelectItem key={kind} value={kind}>
                                            {t(label)}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </Field>
                        <Field id="description" label={t('Description for members (optional)')} error={errors.description}>
                            <Textarea id="description" value={data.description} onChange={(e) => setData('description', e.target.value)} />
                        </Field>
                        <label className="flex items-center gap-2 text-sm font-medium">
                            <Checkbox checked={data.is_active} onCheckedChange={(on) => setData('is_active', on === true)} />
                            {t('Members can request it')}
                        </label>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Available hours')}</CardTitle>
                        <CardDescription>{t('When members can ask for it. The office can book at any time.')}</CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <div className="space-y-2">
                            {weekdayNames(locale, 'long').map((name, day) => {
                                const hours = data.weekly_hours[day];
                                const error = (errors as Record<string, string>)[`weekly_hours.${day}.to`] ?? (errors as Record<string, string>)[`weekly_hours.${day}.from`];
                                return (
                                    <div key={name}>
                                        <div className="flex min-h-9 flex-wrap items-center gap-3">
                                            <label className="flex w-32 items-center gap-2 text-sm">
                                                <Checkbox checked={Boolean(hours)} onCheckedChange={(on) => setHours(day, on === true ? USUAL_HOURS : null)} />
                                                {name}
                                            </label>
                                            {hours ? (
                                                <>
                                                    <Input type="time" required className="w-32" aria-label={`${name}: ${t('Opens')}`} value={hours.from} onChange={(e) => setHours(day, { ...hours, from: e.target.value })} />
                                                    <Input type="time" required className="w-32" aria-label={`${name}: ${t('Closes')}`} value={hours.to} onChange={(e) => setHours(day, { ...hours, to: e.target.value })} />
                                                </>
                                            ) : (
                                                <span className="text-sm text-muted-foreground">{t('Closed')}</span>
                                            )}
                                        </div>
                                        {error && <p className="text-sm text-red-600 dark:text-red-400">{error}</p>}
                                    </div>
                                );
                            })}
                        </div>
                        <label className="flex items-center gap-2 text-sm font-medium">
                            <Checkbox checked={data.allows_overnight} onCheckedChange={(on) => setData('allows_overnight', on === true)} />
                            {t('Can be booked for more than one day')}
                        </label>
                        <p className="text-xs text-muted-foreground">{t('Then only the start and end have to be in the hours above, such as picking up and returning an item.')}</p>
                        <div className="grid gap-4 sm:grid-cols-2">
                            {number('notice_days', t('Days of notice needed'), t('0 allows requests for the same day.'), 0, true)}
                            {number('advance_days', t('Most days ahead (optional)'), t('Leave blank for no limit.'), 1, false)}
                            {number('max_hours', t('Longest booking, in hours (optional)'), t('Leave blank for no limit.'), 1, false)}
                            {number('buffer_minutes', t('Minutes between bookings'), t('Kept free to clean and set up. This applies to the office too.'), 0, true)}
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Fee')}</CardTitle>
                        <CardDescription>{t('Charged for each booking and invoiced when you approve it. You can change it for each request.')}</CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <Field id="fee" label={t('Fee')} hint={t('0 for no fee.')} error={errors.fee}>
                            <Input id="fee" type="number" required min="0" step="0.01" className="w-36" value={data.fee} onChange={(e) => setData('fee', e.target.value)} />
                        </Field>
                        <Field id="gl_account_id" label={t('GL account')} hint={t('Needed for a fee.')} error={errors.gl_account_id}>
                            <Select value={data.gl_account_id ? String(data.gl_account_id) : ''} onValueChange={(id) => setData('gl_account_id', Number(id))}>
                                <SelectTrigger id="gl_account_id">
                                    <SelectValue placeholder={t('Choose an account')} />
                                </SelectTrigger>
                                <SelectContent>
                                    {glAccounts.map((account) => (
                                        <SelectItem key={account.id} value={String(account.id)}>
                                            {account.account_code} - {account.account_name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </Field>
                    </CardContent>
                </Card>

                <div className="flex gap-2">
                    <Button type="submit" disabled={processing}>
                        {t('Save')}
                    </Button>
                    <Button asChild variant="outline">
                        <Link href={LIST}>{t('Cancel')}</Link>
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
