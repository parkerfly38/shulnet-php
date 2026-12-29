import AsyncMemberSelect from '@/components/async-member-select';
import FlashMessages from '@/components/seating/flash-messages';
import { type Batch, cell, link, notice, PATH, QuietNotice, segments, useAudienceLabel, useProgress } from '@/components/text-messages/shared';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import axios from 'axios';
import { X } from 'lucide-react';
import { type FormEvent, useEffect, useState } from 'react';

interface Props {
    ready: boolean;
    quietUntil: string | null;
    timezone: string;
    prefix: string;
    suffix: string;
    maxLength: number;
    committees: { id: number; name: string }[];
    events: { id: number; name: string; date: string }[];
    batches: { data: Batch[]; prev_page_url: string | null; next_page_url: string | null };
}

interface Chosen {
    id: number;
    name: string;
}

interface Count {
    members: number;
    texts: number;
    guests: number;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Text Messages', href: PATH },
];
const select = 'h-9 w-full rounded-md border border-input bg-background px-3 text-sm';

export default function TextMessages({ ready, quietUntil, timezone, prefix, suffix, maxLength, committees, events, batches }: Readonly<Props>) {
    const { t, locale } = useTranslation();
    const audienceLabel = useAudienceLabel();
    const progress = useProgress();
    const [chosen, setChosen] = useState<Chosen[]>([]);
    const [count, setCount] = useState<Count | null>(null);
    const { data, setData, post, processing, errors, transform } = useForm({ audience: '', committee_id: '', event_id: '', body: '' });

    const memberIds = chosen.map((m) => m.id);
    const idList = memberIds.join(',');
    const complete =
        data.audience === 'members' ||
        (data.audience === 'committee' && data.committee_id !== '') ||
        (data.audience === 'event' && data.event_id !== '') ||
        (data.audience === 'chosen' && idList !== '');

    useEffect(() => {
        setCount(null);
        if (!complete) return;

        const request = new AbortController();
        axios
            .post<Count>(
                `${PATH}/count`,
                { audience: data.audience, committee_id: data.committee_id, event_id: data.event_id, member_ids: idList ? idList.split(',').map(Number) : [] },
                { signal: request.signal },
            )
            .then((response) => setCount(response.data))
            .catch(() => undefined);

        return () => request.abort();
    }, [complete, data.audience, data.committee_id, data.event_id, idList]);

    const full = `${prefix}${data.body.trim()}${suffix}`;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (!count || !window.confirm(t('Send this text to :count phones?', { count: count.texts }))) return;
        transform((form) => ({ ...form, member_ids: memberIds }));
        post(PATH, { preserveScroll: 'errors' });
    };

    const error = (message?: string) => message && <p className="text-sm text-destructive">{message}</p>;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Text Messages')} />
            <div className="max-w-5xl space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold">{t('Text Messages')}</h1>
                        <p className="text-muted-foreground">{t('Short-notice news by text. Only members who agreed to texts get them.')}</p>
                    </div>
                    <Button variant="outline" asChild>
                        <Link href={`${PATH}/log`}>{t('All texts')}</Link>
                    </Button>
                </div>
                <FlashMessages />
                {!ready && (
                    <p className={notice}>
                        {t('Text messages are not set up. An administrator can enter the Twilio account under Settings, Integrations.')}
                    </p>
                )}
                {ready && <QuietNotice until={quietUntil} timezone={timezone} />}

                <form onSubmit={submit}>
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('New text')}</CardTitle>
                            <CardDescription>{t('To add someone, turn on texts on their member page or ask them to do it under My Information.')}</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-5">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="audience">{t('Send to')}</Label>
                                    <select id="audience" required className={select} value={data.audience} onChange={(e) => setData('audience', e.target.value)}>
                                        <option value="">{t('Choose who gets it')}</option>
                                        <option value="members">{t('All members')}</option>
                                        <option value="committee">{t('A committee')}</option>
                                        <option value="event">{t('People registered for an event')}</option>
                                        <option value="chosen">{t('Members I choose')}</option>
                                    </select>
                                    {error(errors.audience)}
                                </div>
                                {data.audience === 'committee' && (
                                    <div className="space-y-2">
                                        <Label htmlFor="committee_id">{t('Committee')}</Label>
                                        <select id="committee_id" required className={select} value={data.committee_id} onChange={(e) => setData('committee_id', e.target.value)}>
                                            <option value="">{t('Choose a committee')}</option>
                                            {committees.map((c) => (
                                                <option key={c.id} value={c.id}>
                                                    {c.name}
                                                </option>
                                            ))}
                                        </select>
                                        {error(errors.committee_id)}
                                    </div>
                                )}
                                {data.audience === 'event' && (
                                    <div className="space-y-2">
                                        <Label htmlFor="event_id">{t('Event')}</Label>
                                        <select id="event_id" required className={select} value={data.event_id} onChange={(e) => setData('event_id', e.target.value)}>
                                            <option value="">{t('Choose an event')}</option>
                                            {events.map((event) => (
                                                <option key={event.id} value={event.id}>
                                                    {`${event.name} (${new Date(`${event.date}T00:00:00`).toLocaleDateString(locale)})`}
                                                </option>
                                            ))}
                                        </select>
                                        {error(errors.event_id)}
                                    </div>
                                )}
                                {data.audience === 'chosen' && (
                                    <div className="space-y-2">
                                        <Label>{t('Members')}</Label>
                                        <AsyncMemberSelect
                                            placeholder={t('Search members...')}
                                            onSelect={(m) =>
                                                setChosen((list) => (list.some((c) => c.id === m.id) ? list : [...list, { id: m.id, name: `${m.first_name} ${m.last_name}` }]))
                                            }
                                        />
                                        <ul className="flex flex-wrap gap-2">
                                            {chosen.map((m) => (
                                                <li key={m.id} className="flex items-center gap-1 rounded-md border px-2 py-1 text-sm">
                                                    <bdi>{m.name}</bdi>
                                                    <button type="button" aria-label={t('Remove :name', { name: m.name })} onClick={() => setChosen((list) => list.filter((c) => c.id !== m.id))}>
                                                        <X className="h-3 w-3" aria-hidden />
                                                    </button>
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
                                )}
                            </div>

                            <div role="status" className="text-sm text-muted-foreground">
                                {count && (
                                    <>
                                        <p>{t('Phones that will get it: :texts. People in this group: :members.', { texts: count.texts, members: count.members })}</p>
                                        {count.guests > 0 && <p>{t('Guests with no member record, who get no texts: :count', { count: count.guests })}</p>}
                                    </>
                                )}
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="body">{t('Message')}</Label>
                                <Textarea id="body" dir="auto" required rows={4} maxLength={maxLength} value={data.body} onChange={(e) => setData('body', e.target.value)} />
                                {error(errors.body)}
                            </div>

                            {data.body.trim() !== '' && (
                                <div className="space-y-1">
                                    <p className="text-sm font-medium">{t('What they will see')}</p>
                                    <p dir="auto" className="max-w-sm rounded-lg bg-muted px-3 py-2 text-sm break-words whitespace-pre-wrap">
                                        {full}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {t('Twilio bills this as :count per phone. Hebrew letters and emoji make a message count as more.', { count: segments(full) })}
                                    </p>
                                </div>
                            )}

                            <Button type="submit" disabled={!ready || processing || !count || count.texts === 0}>
                                {t('Send text')}
                            </Button>
                        </CardContent>
                    </Card>
                </form>

                <section className="space-y-2">
                    <h2 className="text-lg font-semibold">{t('Sent by the office')}</h2>
                    {batches.data.length === 0 ? (
                        <p className="text-muted-foreground">{t('No texts yet.')}</p>
                    ) : (
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="border-b bg-muted/50">
                                    <tr>
                                        {[t('Date'), t('Message'), t('Sent to'), t('Sent by'), t('Status')].map((heading) => (
                                            <th key={heading} scope="col" className={`${cell} font-medium`}>
                                                {heading}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {batches.data.map((batch) => (
                                        <tr key={batch.id}>
                                            <td className={`${cell} whitespace-nowrap`}>
                                                <Link href={`${PATH}/${batch.id}`} className={link}>
                                                    {new Date(batch.created_at).toLocaleString(locale, { dateStyle: 'medium', timeStyle: 'short' })}
                                                </Link>
                                            </td>
                                            <td className={cell}>
                                                <p dir="auto" className="line-clamp-2 max-w-sm break-words">
                                                    {batch.body}
                                                </p>
                                            </td>
                                            <td className={cell}>{audienceLabel(batch)}</td>
                                            <td className={cell}>
                                                <bdi>{batch.created_by_name}</bdi>
                                            </td>
                                            <td className={cell}>{progress(batch)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                    <div className="flex gap-2">
                        {batches.prev_page_url && (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={batches.prev_page_url}>{t('Previous')}</Link>
                            </Button>
                        )}
                        {batches.next_page_url && (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={batches.next_page_url}>{t('Next')}</Link>
                            </Button>
                        )}
                    </div>
                </section>
            </div>
        </AppLayout>
    );
}
