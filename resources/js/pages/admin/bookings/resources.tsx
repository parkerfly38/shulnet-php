import { KIND_LABELS, type ResourceKind, weekdayNames, type WeeklyHours } from '@/components/bookings/types';
import { useMoney } from '@/components/fundraising/shared';
import FlashMessages from '@/components/seating/flash-messages';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';

interface Resource {
    id: number;
    name: string;
    kind: ResourceKind;
    is_active: boolean;
    fee: string;
    weekly_hours: WeeklyHours;
    bookings_count: number;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Bookings', href: '/admin/bookings' },
    { title: 'Rooms and Items', href: '/admin/bookings/resources' },
];

export default function BookableResources({ resources }: Readonly<{ resources: Resource[] }>) {
    const { t, locale } = useTranslation();
    const money = useMoney();
    const days = weekdayNames(locale, 'short');

    const remove = (resource: Resource) => {
        if (confirm(t('Delete ":name"?', { name: resource.name }))) router.delete(`/admin/bookings/resources/${resource.id}`, { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Rooms and Items')} />
            <div className="flex max-w-4xl flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-3xl font-bold tracking-tight">{t('Rooms and Items')}</h1>
                    <Button asChild>
                        <Link href="/admin/bookings/resources/create">
                            <Plus className="me-2 h-4 w-4" />
                            {t('Add a room or item')}
                        </Link>
                    </Button>
                </div>
                <FlashMessages />

                {resources.length === 0 ? (
                    <p className="rounded-xl border border-dashed p-12 text-center text-muted-foreground">{t('Nothing to book yet. Add a room or an item, such as a Torah scroll.')}</p>
                ) : (
                    <ul className="divide-y rounded-lg border">
                        {resources.map((resource) => {
                            const open = days.filter((_, day) => resource.weekly_hours[day]);
                            return (
                                <li key={resource.id} className="flex items-start justify-between gap-3 p-4">
                                    <div className="min-w-0">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <bdi className="font-semibold">{resource.name}</bdi>
                                            <Badge variant="outline">{t(KIND_LABELS[resource.kind])}</Badge>
                                            {!resource.is_active && <Badge variant="secondary">{t('Closed to requests')}</Badge>}
                                        </div>
                                        <p className="mt-1 text-sm text-muted-foreground">
                                            {open.length > 0 ? open.join(', ') : t('No open days')} · {Number(resource.fee) > 0 ? money(resource.fee) : t('No fee')}
                                        </p>
                                    </div>
                                    <div className="flex shrink-0">
                                        <Button asChild variant="ghost" size="icon">
                                            <Link href={`/admin/bookings/resources/${resource.id}/edit`} aria-label={`${t('Edit')}: ${resource.name}`}>
                                                <Pencil className="h-4 w-4" />
                                            </Link>
                                        </Button>
                                        {resource.bookings_count === 0 && (
                                            <Button variant="ghost" size="icon" aria-label={`${t('Delete')}: ${resource.name}`} onClick={() => remove(resource)}>
                                                <Trash2 className="h-4 w-4" />
                                            </Button>
                                        )}
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
