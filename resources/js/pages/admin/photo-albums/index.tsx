import AlbumCard from '@/components/photo-albums/album-card';
import { type ListedAlbum } from '@/components/photo-albums/types';
import FlashMessages from '@/components/seating/flash-messages';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { Images, Plus } from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Photo Albums', href: '/admin/photo-albums' },
];

export default function PhotoAlbumsIndex({ albums }: Readonly<{ albums: ListedAlbum[] }>) {
    const { t } = useTranslation();

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Photo Albums')} />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">{t('Photo Albums')}</h1>
                        <p className="mt-1 text-muted-foreground">{t('Share photos with everyone or with members only.')}</p>
                    </div>
                    <Button asChild><Link href="/admin/photo-albums/create"><Plus className="me-2 h-4 w-4" />{t('New Album')}</Link></Button>
                </div>
                <FlashMessages />

                {albums.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 rounded-xl border border-dashed p-12 text-center">
                        <Images className="h-10 w-10 text-muted-foreground" />
                        <p className="text-muted-foreground">{t('No albums yet.')}</p>
                    </div>
                ) : (
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                        {albums.map((album) => (
                            <AlbumCard key={album.id} album={album} href={`/admin/photo-albums/${album.id}`}>
                                {!album.is_published && <span className="rounded-full border border-amber-400 px-2 py-0.5">{t('Not published')}</span>}
                            </AlbumCard>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
