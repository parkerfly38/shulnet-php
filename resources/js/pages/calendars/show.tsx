import { useTranslation } from '@/hooks/use-translation';
import React, { useMemo } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { ArrowLeft, Calendar, Users, Globe, Plus, Edit, Trash2, Rss, Code, ExternalLink } from 'lucide-react';
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { type BreadcrumbItem } from '@/types';



interface Calendar {
    id: number;
    name: string;
    members_only: boolean;
    public: boolean;
    board_id: number | null;
    board?: { id: number; name: string } | null;
    created_at: string;
    updated_at: string;
}

interface CalendarShowProps {
    calendar: Calendar;
    audience: string;
    links: { page: string; feed: string; widget: string } | null;
}

function CopyField({ label, value }: { label: string; value: string }) {
    const { t } = useTranslation();
    return (
        <div>
            <p className="text-sm font-medium text-gray-700 dark:text-gray-300">{label}</p>
            <div className="mt-1 flex gap-2">
                <input readOnly value={value} aria-label={label} onFocus={(e) => e.currentTarget.select()} className="w-full rounded-md border bg-gray-50 px-2 py-1 font-mono text-xs dark:bg-gray-900" />
                <Button type="button" variant="outline" size="sm" onClick={() => navigator.clipboard?.writeText(value)}>
                    {t('Copy')}
                </Button>
            </div>
        </div>
    );
}

export default function CalendarShow({ calendar, audience, links }: CalendarShowProps) {
    const { t } = useTranslation();
    const breadcrumbs: BreadcrumbItem[] = useMemo(() => [
    {
        title: 'Dashboard',
        href: '/dashboard',
    },
    {
        title: 'Calendars',
        href: '/admin/calendars',
    },
    {
        title: calendar.name,
        href: `/admin/calendars/${calendar.id}`,
    }
    ], [calendar.name, calendar.id]);
    const handleDelete = () => {
        if (confirm(`Are you sure you want to delete the calendar "${calendar.name}"? This will also delete all associated events.`)) {
            router.delete(`/admin/calendars/${calendar.id}`);
        }
    };

    const formatDate = (dateString: string) => {
        return new Date(dateString).toLocaleDateString('en-US', {
            year: 'numeric',
            month: 'long',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        });
    };

    const getVisibilityBadges = () => {
        const badges = [];
        
        if (calendar.public) {
            badges.push(
                <Badge key="public" variant="default" className="bg-green-100 text-green-800">
                    <Globe className="h-3 w-3 me-1" />
                    {t('Public')}
                </Badge>
            );
        }
        
        if (calendar.members_only) {
            badges.push(
                <Badge key="members" variant="secondary">
                    <Users className="h-3 w-3 me-1" />
                    {t('Members Only')}
                </Badge>
            );
        }
        
        if (calendar.board_id) {
            badges.push(
                <Badge key="board" variant="secondary">
                    {calendar.board?.name ?? t('Board')}
                </Badge>
            );
        } else if (!calendar.public && !calendar.members_only) {
            badges.push(
                <Badge key="private" variant="outline">
                    {t('Administrators only')}
                </Badge>
            );
        }
        
        return badges;
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={calendar.name} />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                {/* Header */}
                <div className="flex items-center justify-between">
                    <div className="flex items-center gap-4">
                        <div>
                            <h1 className="text-2xl font-bold text-gray-900 dark:text-gray-100 flex items-center gap-2">
                                <Calendar className="h-6 w-6" />
                                {calendar.name}
                            </h1>
                            <div className="flex items-center gap-2 mt-1">
                                {getVisibilityBadges()}
                            </div>
                        </div>
                    </div>
                    <div className="flex items-center space-x-2">
                        <Link href={`/admin/events?calendar=${calendar.id}`}>
                            <Button variant="outline">
                                <Calendar className="h-4 w-4 me-2" />
                                {t('View Events')}
                            </Button>
                        </Link>
                        <Link href={`/admin/calendars/${calendar.id}/edit`}>
                            <Button variant="outline">
                                <Edit className="h-4 w-4 me-2" />
                                {t('Edit')}
                            </Button>
                        </Link>
                        <Button 
                            variant="outline"
                            onClick={handleDelete}
                            className="text-red-600 hover:text-red-800"
                        >
                            <Trash2 className="h-4 w-4 me-2" />
                            {t('Delete')}
                        </Button>
                    </div>
                </div>

                <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    {/* Calendar Details */}
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Calendar Details')}</CardTitle>
                            <CardDescription>
                                {t('Information about this calendar')}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div>
                                <label className="text-sm font-medium text-gray-500">{t('Calendar Name')}</label>
                                <p className="text-gray-900 dark:text-gray-100 font-medium">{calendar.name}</p>
                            </div>
                            
                            <div>
                                <label className="text-sm font-medium text-gray-500">{t('Visibility')}</label>
                                <div className="flex items-center gap-2 mt-1">
                                    {getVisibilityBadges()}
                                </div>
                                <p className="text-sm text-gray-600 mt-1">{audience}</p>
                            </div>

                            <div>
                                <label className="text-sm font-medium text-gray-500">{t('Created')}</label>
                                <p className="text-gray-900 dark:text-gray-100">{formatDate(calendar.created_at)}</p>
                            </div>

                            <div>
                                <label className="text-sm font-medium text-gray-500">{t('Last Updated')}</label>
                                <p className="text-gray-900 dark:text-gray-100">{formatDate(calendar.updated_at)}</p>
                            </div>
                        </CardContent>
                    </Card>

                    {/* Quick Actions */}
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Quick Actions')}</CardTitle>
                            <CardDescription>
                                {t('Common actions for this calendar')}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <Link href={`/admin/events/create?calendar=${calendar.id}`} className="block">
                                <Button variant="outline" className="w-full justify-start">
                                    <Plus className="h-4 w-4 me-2" />
                                    {t('Add Event to this Calendar')}
                                </Button>
                            </Link>

                            <Link href={`/admin/events?calendar=${calendar.id}`} className="block">
                                <Button variant="outline" className="w-full justify-start">
                                    <Calendar className="h-4 w-4 me-2" />
                                    {t('View All Events')}
                                </Button>
                            </Link>

                            <Link href={`/admin/calendars/${calendar.id}/edit`} className="block">
                                <Button variant="outline" className="w-full justify-start">
                                    <Edit className="h-4 w-4 me-2" />
                                    {t('Edit Calendar Settings')}
                                </Button>
                            </Link>
                        </CardContent>
                    </Card>
                </div>

                {/* Visibility Information */}
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Rss className="h-5 w-5" />
                            {t('Share this calendar')}
                        </CardTitle>
                        <CardDescription>
                            {links
                                ? t('Anyone can open these links. Members can also subscribe to a private feed from the member portal.')
                                : t('Make this calendar public (and not members only) to get a public page, a subscribable feed and a website widget.')}
                        </CardDescription>
                    </CardHeader>
                    {links && (
                        <CardContent className="space-y-4">
                            <a href={links.page} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-sm text-blue-700 hover:underline dark:text-blue-400">
                                <ExternalLink className="h-4 w-4" />
                                {t('Open the public calendar')}
                            </a>
                            <CopyField label={t('Calendar feed (iCal) — paste into Google Calendar, Apple Calendar or Outlook')} value={links.feed} />
                            <CopyField
                                label={t('Website widget — paste into an HTML Publisher page or any website')}
                                value={`<iframe src="${links.widget}" title="${calendar.name.replace(/"/g, '&quot;')}" style="width:100%;max-width:420px;height:420px;border:0"></iframe>`}
                            />
                            <p className="flex items-center gap-1 text-xs text-gray-500">
                                <Code className="h-3 w-3" />
                                {t('Add &limit=10 to the widget address to show more events.')}
                            </p>
                        </CardContent>
                    )}
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Visibility Information')}</CardTitle>
                        <CardDescription>
                            {t('Understanding calendar visibility settings')}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div className="space-y-3 text-sm">
                            <div className="flex items-start gap-3">
                                <Globe className="h-4 w-4 mt-0.5 text-green-600" />
                                <div>
                                    <p className="font-medium">{t('Public Calendar')}</p>
                                    <p className="text-gray-600">
                                        {calendar.public 
                                            ? "This calendar is visible to everyone, including non-members."
                                            : "This calendar is not public."
                                        }
                                    </p>
                                </div>
                            </div>
                            
                            <div className="flex items-start gap-3">
                                <Users className="h-4 w-4 mt-0.5 text-blue-600" />
                                <div>
                                    <p className="font-medium">{t('Members Only')}</p>
                                    <p className="text-gray-600">
                                        {calendar.members_only 
                                            ? "This calendar requires member authentication to view."
                                            : "This calendar does not require member authentication."
                                        }
                                    </p>
                                </div>
                            </div>

                            {calendar.board_id ? (
                                <div className="bg-gray-50 p-3 rounded-lg">
                                    <p className="text-sm text-gray-700">
                                        <strong>{t('Board calendar:')}</strong> {t('Current members of')} {calendar.board?.name ?? t('this board')} {t('can view this calendar after they sign in.')}
                                    </p>
                                </div>
                            ) : !calendar.public && !calendar.members_only && (
                                <div className="bg-gray-50 p-3 rounded-lg">
                                    <p className="text-sm text-gray-700">
                                        <strong>{t('Administrators only:')}</strong> {t('This calendar is only accessible to administrators and will not be visible to members or the public.')}
                                    </p>
                                </div>
                            )}
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}