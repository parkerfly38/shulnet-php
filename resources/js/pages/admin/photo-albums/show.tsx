import LibraryDialog, { type LibraryImage } from '@/components/photo-albums/library-dialog';
import { type Album, type Photo } from '@/components/photo-albums/types';
import { PHOTO_TYPES, usePhotoUpload } from '@/components/photo-albums/use-photo-upload';
import FlashMessages from '@/components/seating/flash-messages';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, ExternalLink, Images, Pencil, Star, Trash2, Upload } from 'lucide-react';
import { type DragEvent, useRef, useState } from 'react';

interface Props {
    album: Album;
    photos: Photo[];
    links: { page: string; widget: string };
    filesToMove: number;
    maxBytes: number;
    libraryLimit: number;
    library?: LibraryImage[];
}

export default function PhotoAlbumShow({ album, photos, links, filesToMove, maxBytes, libraryLimit, library }: Readonly<Props>) {
    const { t } = useTranslation();
    const base = `/admin/photo-albums/${album.id}`;
    const picker = useRef<HTMLInputElement>(null);
    const [libraryOpen, setLibraryOpen] = useState(false);
    const { upload, uploading, state } = usePhotoUpload(`${base}/photos`, maxBytes, () => router.reload({ only: ['photos', 'filesToMove'] }));

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Dashboard', href: '/dashboard' },
        { title: 'Photo Albums', href: '/admin/photo-albums' },
        { title: album.title, href: base },
    ];
    const embedCode = `<iframe src="${links.widget}" title="${album.title.replace(/&/g, '&amp;').replace(/"/g, '&quot;')}" style="width:100%;height:480px;border:0"></iframe>`;

    const drop = (e: DragEvent) => {
        e.preventDefault();
        upload([...e.dataTransfer.files]);
    };
    const move = (from: number, to: number) => {
        const ids = photos.map((photo) => photo.id);
        ids.splice(to, 0, ...ids.splice(from, 1));
        router.put(`${base}/order`, { photo_ids: ids }, { preserveScroll: true });
    };
    // async, so clicking another button straight after typing doesn't cancel the save
    const saveCaption = (photo: Photo, caption: string) => {
        if (caption !== (photo.caption ?? '')) router.put(`${base}/photos/${photo.id}`, { caption }, { preserveScroll: true, async: true });
    };
    const openLibrary = () => {
        setLibraryOpen(true);
        router.reload({ only: ['library'] });
    };
    const destroyAlbum = () => {
        if (confirm(t('Delete this album and all its photos? This cannot be undone.'))) router.delete(base);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={album.title} />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">{album.title}</h1>
                        <p className="mt-1 text-muted-foreground">
                            {album.members_only ? t('Members only') : t('Everyone')} · {album.is_published ? t('Published') : t('Not published')}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline"><a href={links.page} target="_blank" rel="noreferrer"><ExternalLink className="me-2 h-4 w-4" />{t('View album')}</a></Button>
                        <Button asChild variant="outline"><Link href={`${base}/edit`}><Pencil className="me-2 h-4 w-4" />{t('Edit')}</Link></Button>
                        <Button variant="destructive" onClick={destroyAlbum}><Trash2 className="me-2 h-4 w-4" />{t('Delete')}</Button>
                    </div>
                </div>
                <FlashMessages />

                {filesToMove > 0 && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded border border-amber-300 bg-amber-50 px-4 py-3 text-amber-900 dark:border-amber-800 dark:bg-amber-900/20 dark:text-amber-200">
                        <p>
                            {album.members_only
                                ? t('Photos not private yet: :count. The album is hidden from visitors, but anyone who kept a photo\'s address can still open it.', { count: filesToMove })
                                : t('Photos still to move to public storage: :count. Visitors can already see them.', { count: filesToMove })}
                        </p>
                        <Button size="sm" onClick={() => router.post(`${base}/move-files`, {}, { preserveScroll: true })}>{t('Finish moving')}</Button>
                    </div>
                )}

                <div onDragOver={(e) => e.preventDefault()} onDrop={drop} className="flex flex-col items-center gap-3 rounded-xl border border-dashed p-6 text-center">
                    <input
                        ref={picker}
                        type="file"
                        multiple
                        accept={PHOTO_TYPES.join(',')}
                        className="hidden"
                        aria-label={t('Upload photos')}
                        onChange={(e) => {
                            upload([...(e.target.files ?? [])]);
                            e.target.value = '';
                        }}
                    />
                    <div className="flex flex-wrap justify-center gap-2">
                        <Button disabled={uploading} onClick={() => picker.current?.click()}><Upload className="me-2 h-4 w-4" />{t('Upload photos')}</Button>
                        <Button variant="outline" disabled={uploading} onClick={openLibrary}><Images className="me-2 h-4 w-4" />{t('Add from the asset library')}</Button>
                    </div>
                    <p className="text-sm text-muted-foreground">{t('Choose as many as you like, or drop them here. JPEG, PNG or WebP, up to :size MB each.', { size: Math.floor(maxBytes / 1048576) })}</p>
                    {state && (
                        <div className="w-full max-w-md space-y-2" aria-live="polite">
                            <progress className="w-full" value={state.done} max={state.total} />
                            <p className="text-sm">
                                {uploading
                                    ? t('Uploading: :done of :total. Keep this page open.', { done: state.done, total: state.total })
                                    : t('Photos added: :count', { count: state.done - state.failures.length })}
                            </p>
                            {state.failures.length > 0 && (
                                <ul className="space-y-1 text-start text-sm text-red-600">
                                    {state.failures.map((failure, index) => <li key={index}>{failure.name}: {failure.reason}</li>)}
                                </ul>
                            )}
                        </div>
                    )}
                </div>

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                    {photos.map((photo, index) => (
                        <div key={photo.id} className="overflow-hidden rounded-xl border bg-card shadow-sm">
                            <a href={photo.full} target="_blank" rel="noreferrer"><img src={photo.thumb} alt={photo.alt || photo.name} loading="lazy" className="aspect-[4/3] w-full bg-muted object-cover" /></a>
                            <div className="space-y-2 p-3">
                                <Input
                                    defaultValue={photo.caption ?? ''}
                                    maxLength={255}
                                    placeholder={t('Caption')}
                                    aria-label={t('Caption for :name', { name: photo.name })}
                                    onBlur={(e) => saveCaption(photo, e.target.value)}
                                />
                                <div className="flex items-center gap-1">
                                    <Button size="icon" variant="ghost" disabled={index === 0} onClick={() => move(index, index - 1)} aria-label={t('Move earlier')} title={t('Move earlier')}><ChevronLeft className="h-4 w-4 rtl:rotate-180" /></Button>
                                    <Button size="icon" variant="ghost" disabled={index === photos.length - 1} onClick={() => move(index, index + 1)} aria-label={t('Move later')} title={t('Move later')}><ChevronRight className="h-4 w-4 rtl:rotate-180" /></Button>
                                    {index === 0 ? (
                                        <span className="flex items-center gap-1 px-2 text-xs text-muted-foreground"><Star className="h-3 w-3 fill-current" />{t('Cover')}</span>
                                    ) : (
                                        <Button size="sm" variant="ghost" onClick={() => move(index, 0)}>{t('Make cover')}</Button>
                                    )}
                                    <Button size="icon" variant="ghost" className="ms-auto text-red-600" onClick={() => confirm(t('Delete this photo?')) && router.delete(`${base}/photos/${photo.id}`, { preserveScroll: true })} aria-label={t('Delete photo')} title={t('Delete photo')}><Trash2 className="h-4 w-4" /></Button>
                                </div>
                            </div>
                        </div>
                    ))}
                </div>

                <Card>
                    <CardHeader><CardTitle>{t('Put this album on a web page')}</CardTitle></CardHeader>
                    <CardContent className="space-y-2">
                        <p className="text-sm text-muted-foreground">
                            {album.members_only
                                ? t('Paste this into an HTML Publisher page. Visitors who aren\'t logged in get a link to log in instead of the photos.')
                                : t('Paste this into an HTML Publisher page or any website.')}{' '}
                            {!album.is_published && t('It works once the album is published.')}
                        </p>
                        <div className="flex gap-2">
                            <Input readOnly dir="ltr" value={embedCode} aria-label={t('Put this album on a web page')} onFocus={(e) => e.currentTarget.select()} className="font-mono text-xs" />
                            <Button variant="outline" onClick={() => navigator.clipboard?.writeText(embedCode)}>{t('Copy')}</Button>
                        </div>
                        <p className="text-xs text-muted-foreground">{t('It shows the first 12 photos. Add ?limit=24 to the address in the code to show more.')}</p>
                    </CardContent>
                </Card>
            </div>
            {libraryOpen && <LibraryDialog albumId={album.id} images={library} limit={libraryLimit} onClose={() => setLibraryOpen(false)} />}
        </AppLayout>
    );
}
