import { formatDay } from '@/components/personal-dates/types';
import FlashMessages from '@/components/seating/flash-messages';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

interface YahrzeitSummary {
    id: number;
    name: string;
    hebrew_name: string | null;
    hebrew_day_of_death: number | null;
    hebrew_month_of_death: string | null;
    hebrew_year_of_death: number | null;
    date_of_death: string | null;
    members: { id: number; name: string; relationship: string | null }[];
}

interface Submission extends YahrzeitSummary {
    notes: string | null;
    submitted_on: string;
    matches: YahrzeitSummary[];
}

interface Props {
    yahrzeits: { data: Submission[]; total: number; prev_page_url: string | null; next_page_url: string | null };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Yahrzeits', href: '/admin/yahrzeits' },
    { title: 'Yahrzeits to review', href: '/admin/yahrzeits/review' },
];

export default function YahrzeitReview({ yahrzeits }: Readonly<Props>) {
    const { t, locale } = useTranslation();
    const [busy, setBusy] = useState(false);

    const decide = (id: number, decision: 'accept' | 'decline', data: { existing_id?: number } = {}) =>
        router.post(`/admin/yahrzeits/review/${id}/${decision}`, data, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });

    const dates = (yahrzeit: YahrzeitSummary) =>
        [
            [yahrzeit.hebrew_day_of_death, yahrzeit.hebrew_month_of_death && t(yahrzeit.hebrew_month_of_death), yahrzeit.hebrew_year_of_death].filter(Boolean).join(' '),
            yahrzeit.date_of_death && formatDay(yahrzeit.date_of_death, locale),
        ]
            .filter(Boolean)
            .join(' · ');
    const people = (yahrzeit: YahrzeitSummary) => yahrzeit.members.map((member) => (member.relationship ? `${member.name} (${member.relationship})` : member.name)).join(', ');

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Yahrzeits to review')} />
            <div className="flex h-full max-w-4xl flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-semibold">{t('Yahrzeits to review')}</h1>
                    <p className="text-sm text-muted-foreground">
                        {t('Members added these. They are not in the yahrzeit list, reports or reminders until you accept them.')}
                    </p>
                </div>
                <FlashMessages />

                {yahrzeits.data.length === 0 && <p className="py-8 text-center text-muted-foreground">{t('Nothing to review.')}</p>}

                {yahrzeits.data.map((yahrzeit) => (
                    <Card key={yahrzeit.id}>
                        <CardHeader>
                            <CardTitle className="flex flex-wrap gap-2">
                                {yahrzeit.name}
                                {yahrzeit.hebrew_name && <span dir="auto">{yahrzeit.hebrew_name}</span>}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            <p>{dates(yahrzeit)}</p>
                            <p className="text-muted-foreground">
                                {t('From :member on :date', { member: people(yahrzeit), date: formatDay(yahrzeit.submitted_on, locale) })}
                            </p>
                            {yahrzeit.notes && <p className="whitespace-pre-line">{yahrzeit.notes}</p>}

                            {yahrzeit.matches.length > 0 && (
                                <div className="rounded-md border border-yellow-300 bg-yellow-50 p-3 text-yellow-950 dark:border-yellow-800 dark:bg-yellow-950 dark:text-yellow-100">
                                    <p className="font-medium">{t('Already in the list? These have the same name or Hebrew date.')}</p>
                                    <ul className="mt-2 space-y-2">
                                        {yahrzeit.matches.map((match) => (
                                            <li key={match.id} className="flex flex-wrap items-center justify-between gap-2">
                                                <span>
                                                    <bdi className="font-bold">{match.name}</bdi> · <bdi>{dates(match)}</bdi>
                                                    {match.members.length > 0 && (
                                                        <>
                                                            {' '}
                                                            · <bdi>{people(match)}</bdi>
                                                        </>
                                                    )}
                                                </span>
                                                <Button size="sm" variant="outline" className="text-foreground" disabled={busy} onClick={() => decide(yahrzeit.id, 'accept', { existing_id: match.id })}>
                                                    {t('Link to this one')}
                                                </Button>
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            )}

                            <div className="flex gap-2">
                                <Button disabled={busy} onClick={() => decide(yahrzeit.id, 'accept')}>
                                    {t('Add to the list')}
                                </Button>
                                <Button variant="outline" disabled={busy} onClick={() => decide(yahrzeit.id, 'decline')}>
                                    {t('Decline')}
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                ))}

                {(yahrzeits.prev_page_url || yahrzeits.next_page_url) && (
                    <div className="flex justify-between">
                        {yahrzeits.prev_page_url ? <Link href={yahrzeits.prev_page_url}>{t('Previous')}</Link> : <span />}
                        {yahrzeits.next_page_url && <Link href={yahrzeits.next_page_url}>{t('Next')}</Link>}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
