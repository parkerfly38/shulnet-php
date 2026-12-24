import { useTranslation } from '@/hooks/use-translation';
import { useMemo, useState } from 'react';
import { router, useForm, Head } from '@inertiajs/react';
import { ArrowLeft, Calendar, Users, Globe } from 'lucide-react';
import AppLayout from '@/layouts/app-layout';
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Checkbox } from "@/components/ui/checkbox";
import { Textarea } from "@/components/ui/textarea";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { BreadcrumbItem } from '@/types';

interface BoardOption {
    id: number;
    name: string;
}

interface Calendar {
    id: number;
    name: string;
    slug: string | null;
    description: string | null;
    members_only: boolean;
    public: boolean;
    board_id: number | null;
}

interface CalendarEditProps {
    calendar: Calendar;
    boards: BoardOption[];
}

interface CalendarFormData {
    name: string;
    slug: string;
    description: string;
    members_only: boolean;
    public: boolean;
    board_id: number | null;
}

export default function CalendarEdit({ calendar, boards }: CalendarEditProps) {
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
    
    const { data, setData, put, processing, errors } = useForm<CalendarFormData>({
        name: calendar.name,
        slug: calendar.slug ?? '',
        description: calendar.description ?? '',
        members_only: calendar.members_only,
        public: calendar.public,
        board_id: calendar.board_id,
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        put(`/admin/calendars/${calendar.id}`);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Edit ${calendar.name}`} />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
          {/* Header */}
                <div className="flex items-center gap-4">
                    <div>
                        <h1 className="text-2xl font-bold text-gray-900 dark:text-gray-100">{t('Edit Calendar')}</h1>
                        <p className="text-gray-600 dark:text-gray-400">{t('Update calendar settings')}</p>
                    </div>
                </div>

                <form onSubmit={handleSubmit} className="space-y-6">
                    {/* Basic Information */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Calendar className="h-5 w-5" />
                                {t('Calendar Information')}
                            </CardTitle>
                            <CardDescription>
                                {t('Basic details about the calendar')}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div>
                                <Label htmlFor="name">Calendar Name *</Label>
                                <Input
                                    id="name"
                                    type="text"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    className={errors.name ? 'border-red-500' : ''}
                                    placeholder={t('Enter calendar name...')}
                                />
                                {errors.name && <p className="text-sm text-red-600 mt-1">{errors.name}</p>}
                            </div>
                            <div>
                                <Label htmlFor="slug">{t('Web address name')}</Label>
                                <Input
                                    id="slug"
                                    value={data.slug}
                                    onChange={(e) => setData('slug', e.target.value)}
                                    className={errors.slug ? 'border-red-500' : ''}
                                    placeholder={t('Made from the name if left blank')}
                                />
                                <p className="text-xs text-gray-500 mt-1">{t('Used in the public calendar and feed addresses. Letters, numbers and dashes only.')}</p>
                                {errors.slug && <p className="text-sm text-red-600 mt-1">{errors.slug}</p>}
                            </div>
                            <div>
                                <Label htmlFor="description">{t('Description')}</Label>
                                <Textarea
                                    id="description"
                                    value={data.description}
                                    onChange={(e) => setData('description', e.target.value)}
                                    rows={2}
                                    placeholder={t('Shown on the public calendar page')}
                                />
                                {errors.description && <p className="text-sm text-red-600 mt-1">{errors.description}</p>}
                            </div>
                        </CardContent>
                    </Card>

                    {/* Visibility Settings */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Globe className="h-5 w-5" />
                                {t('Visibility Settings')}
                            </CardTitle>
                            <CardDescription>
                                {t('Choose one audience: public, members only, a board, or administrators only')}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="flex items-center space-x-2">
                                <Checkbox
                                    id="public"
                                    checked={data.public}
                                    onCheckedChange={(checked) => setData({
                                        ...data,
                                        public: checked as boolean,
                                    })}
                                />
                                <Label htmlFor="public" className="flex items-center gap-2">
                                    <Globe className="h-4 w-4" />
                                    {t('Public Calendar')}
                                </Label>
                            </div>
                            <p className="text-sm text-gray-600">
                                {t('Public calendars can be viewed by anyone, including non-members')}
                            </p>

                            <div className="flex items-center space-x-2">
                                <Checkbox
                                    id="members_only"
                                    checked={data.members_only}
                                    onCheckedChange={(checked) => setData({
                                        ...data,
                                        members_only: checked as boolean,
                                    })}
                                />
                                <Label htmlFor="members_only" className="flex items-center gap-2">
                                    <Users className="h-4 w-4" />
                                    {t('Members Only')}
                                </Label>
                            </div>
                            <p className="text-sm text-gray-600">
                                {t('Members only calendars require authentication to view')}
                            </p>

                            <div>
                                <Label htmlFor="board_id">{t('Board')}</Label>
                                <select
                                    id="board_id"
                                    value={data.board_id ?? ''}
                                    onChange={(e) => {
                                        const boardId = e.target.value ? Number(e.target.value) : null;
                                        setData({
                                            ...data,
                                            board_id: boardId,
                                        });
                                    }}
                                    className="mt-1 w-full rounded-md border border-input bg-background px-3 py-2 text-sm"
                                >
                                    <option value="">{t('No board')}</option>
                                    {boards.map((board) => (
                                        <option key={board.id} value={board.id}>{board.name}</option>
                                    ))}
                                </select>
                                <p className="text-sm text-gray-600 mt-1">
                                    {t('A board calendar is visible to current members of that board after they sign in.')}
                                </p>
                                {errors.board_id && <p className="text-sm text-red-600 mt-1">{errors.board_id}</p>}
                            </div>

                            {!data.public && !data.members_only && !data.board_id && (
                                <Alert>
                                    <AlertDescription>
                                        {t('This calendar will be private and only accessible to administrators.')}
                                    </AlertDescription>
                                </Alert>
                            )}

                            {data.public && data.members_only && (
                                <Alert>
                                    <AlertDescription>
                                        <strong>{t('Note:')}</strong> This calendar will be visible to members only (members_only takes precedence over public).
                                    </AlertDescription>
                                </Alert>
                            )}

                            {data.board_id && (data.public || data.members_only) && (
                                <Alert>
                                    <AlertDescription>
                                        {t('A board calendar cannot also be public or members only.')}
                                    </AlertDescription>
                                </Alert>
                            )}
                        </CardContent>
                    </Card>

                    {/* Actions */}
                    <div className="flex items-center justify-end space-x-4">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => router.get('/admin/calendars')}
                        >
                            {t('Cancel')}
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing ? 'Updating...' : 'Update Calendar'}
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}