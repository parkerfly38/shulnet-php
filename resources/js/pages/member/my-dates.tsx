import DateForm from '@/components/personal-dates/date-form';
import { formatDay, formatYearly, type PersonalDate, TYPE_LABELS } from '@/components/personal-dates/types';
import FlashMessages from '@/components/seating/flash-messages';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { CalendarHeart, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';

interface Props {
    dates: PersonalDate[];
    hebrewMonths: string[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'My Dashboard', href: '/member/dashboard' },
    { title: 'My Dates', href: '/member/my-dates' },
];

const STATUS_LABELS = { pending: 'Waiting for office review', declined: 'Not in the synagogue list', official: 'In the synagogue list' };

export default function MyDates({ dates, hebrewMonths }: Readonly<Props>) {
    const { t, locale } = useTranslation();
    const [editing, setEditing] = useState<PersonalDate | 'new' | null>(null);

    const remove = (date: PersonalDate) => {
        if (confirm(t('Delete the date for :name?', { name: date.name }))) {
            router.delete(`/member/my-dates/${date.type === 'yahrzeit' ? 'yahrzeits' : 'events'}/${date.id}`, { preserveScroll: true });
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('My Dates')} />
            <div className="flex h-full max-w-4xl flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">{t('My Dates')}</h1>
                        <p className="mt-1 text-muted-foreground">{t('Yahrzeits you observe, and birthdays and anniversaries of family and friends. Other members never see them.')}</p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {t('They appear on your calendar and in your private calendar feed.')}{' '}
                            <Link href="/member/events" className="text-blue-700 hover:underline dark:text-blue-400">
                                {t('Get the feed')}
                            </Link>
                        </p>
                    </div>
                    <Button onClick={() => setEditing('new')}>
                        <Plus className="me-2 h-4 w-4" />
                        {t('Add a date')}
                    </Button>
                </div>
                <FlashMessages />

                {dates.length === 0 ? (
                    <Card>
                        <CardContent className="flex flex-col items-center gap-3 py-12 text-center">
                            <CalendarHeart className="h-10 w-10 text-muted-foreground" />
                            <p className="text-muted-foreground">{t('No dates yet.')}</p>
                        </CardContent>
                    </Card>
                ) : (
                    <ul className="divide-y rounded-lg border">
                        {dates.map((date) => (
                            <li key={`${date.type}-${date.id}`} className="flex items-start justify-between gap-3 p-4">
                                <div className="min-w-0">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-semibold">{date.name}</span>
                                        {date.hebrew_name && <span dir="auto">{date.hebrew_name}</span>}
                                        <Badge variant="outline">{t(TYPE_LABELS[date.type])}</Badge>
                                        {date.status && <Badge variant={date.status === 'pending' ? 'default' : 'secondary'}>{t(STATUS_LABELS[date.status])}</Badge>}
                                    </div>
                                    {/* bdi keeps an English relationship and a Hebrew date from mixing */}
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        {date.relationship && (
                                            <>
                                                <bdi>{date.relationship}</bdi> ·{' '}
                                            </>
                                        )}
                                        <bdi>{formatYearly(date, locale, t)}</bdi>
                                    </p>
                                    {date.next && <p className="text-sm">{t('Next: :date', { date: formatDay(date.next, locale) })}</p>}
                                    {date.notes && <p className="mt-1 text-sm whitespace-pre-line text-muted-foreground">{date.notes}</p>}
                                </div>
                                {date.status === 'official' ? (
                                    <Button asChild variant="outline" size="sm">
                                        <Link href="/member/yahrzeits">{t('Request Change')}</Link>
                                    </Button>
                                ) : (
                                    <div className="flex shrink-0">
                                        <Button variant="ghost" size="icon" aria-label={`${t('Edit')}: ${date.name}`} onClick={() => setEditing(date)}>
                                            <Pencil className="h-4 w-4" />
                                        </Button>
                                        <Button variant="ghost" size="icon" aria-label={`${t('Delete')}: ${date.name}`} onClick={() => remove(date)}>
                                            <Trash2 className="h-4 w-4" />
                                        </Button>
                                    </div>
                                )}
                            </li>
                        ))}
                    </ul>
                )}

                <Dialog open={editing !== null} onOpenChange={(open) => !open && setEditing(null)}>
                    <DialogContent className="max-h-[90vh] overflow-y-auto" aria-describedby={undefined}>
                        <DialogHeader>
                            <DialogTitle>{editing === 'new' ? t('Add a date') : t('Edit date')}</DialogTitle>
                        </DialogHeader>
                        {editing && <DateForm date={editing === 'new' ? null : editing} hebrewMonths={hebrewMonths} onDone={() => setEditing(null)} />}
                    </DialogContent>
                </Dialog>
            </div>
        </AppLayout>
    );
}
