import InputError from '@/components/input-error';
import { type Album } from '@/components/photo-albums/types';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

export default function PhotoAlbumForm({ album }: Readonly<{ album: Album | null }>) {
    const { t } = useTranslation();
    const { data, setData, post, put, processing, errors } = useForm({
        title: album?.title ?? '',
        description: album?.description ?? '',
        members_only: album?.members_only ?? true,
        is_published: album?.is_published ?? false,
    });

    const back = album ? `/admin/photo-albums/${album.id}` : '/admin/photo-albums';
    const title = album ? 'Edit Album' : 'New Album';
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Dashboard', href: '/dashboard' },
        { title: 'Photo Albums', href: '/admin/photo-albums' },
        { title, href: album ? `${back}/edit` : '/admin/photo-albums/create' },
    ];

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (album) put(back);
        else post(back);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t(title)} />
            <form onSubmit={submit} className="max-w-2xl space-y-4 p-4">
                <h1 className="text-3xl font-bold tracking-tight">{t(title)}</h1>
                <Card>
                    <CardContent className="space-y-4 pt-6">
                        <div className="space-y-1">
                            <Label htmlFor="title">{t('Title')}</Label>
                            <Input id="title" required maxLength={255} value={data.title} onChange={(e) => setData('title', e.target.value)} />
                            <InputError message={errors.title} />
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="description">{t('Description (optional)')}</Label>
                            <Textarea id="description" value={data.description} onChange={(e) => setData('description', e.target.value)} />
                            <InputError message={errors.description} />
                        </div>
                        <fieldset className="space-y-2">
                            <legend className="mb-1 text-sm font-medium">{t('Who can see it')}</legend>
                            {[
                                { value: true, label: t('Members only'), help: t('Visitors must log in with a member account.') },
                                { value: false, label: t('Everyone'), help: t('Anyone can see it without logging in.') },
                            ].map((option) => (
                                <label key={String(option.value)} className="flex items-start gap-2 text-sm">
                                    <input type="radio" name="members_only" className="mt-1" checked={data.members_only === option.value} onChange={() => setData('members_only', option.value)} />
                                    <span>{option.label}<span className="block text-muted-foreground">{option.help}</span></span>
                                </label>
                            ))}
                            <InputError message={errors.members_only} />
                        </fieldset>
                        <label className="flex items-center gap-2 text-sm font-medium">
                            <Checkbox checked={data.is_published} onCheckedChange={(on) => setData('is_published', on === true)} />
                            {t('Published')}
                        </label>
                    </CardContent>
                </Card>
                <div className="flex gap-2">
                    <Button type="submit" disabled={processing}>{processing ? t('Saving...') : t('Save')}</Button>
                    <Button asChild variant="outline"><Link href={back}>{t('Cancel')}</Link></Button>
                </div>
            </form>
        </AppLayout>
    );
}
