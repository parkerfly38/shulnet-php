import AlbumCard from '@/components/photo-albums/album-card';
import PublicPage from '@/components/photo-albums/public-page';
import { type ListedAlbum } from '@/components/photo-albums/types';
import { useTranslation } from '@/hooks/use-translation';
import { Head, Link } from '@inertiajs/react';

export default function PublicPhotoAlbums({ albums, offerLogin }: Readonly<{ albums: ListedAlbum[]; offerLogin: boolean }>) {
    const { t } = useTranslation();

    return (
        <PublicPage>
            <Head title={t('Photo Albums')} />
            <h1 className="text-4xl font-bold tracking-tight">{t('Photo Albums')}</h1>
            {offerLogin && (
                <p><Link href="/login" className="text-blue-700 hover:underline dark:text-blue-400">{t('Members: log in to see more albums.')}</Link></p>
            )}
            {albums.length === 0 ? (
                <p className="text-muted-foreground">{t('No albums yet.')}</p>
            ) : (
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    {albums.map((album) => <AlbumCard key={album.id} album={album} href={`/photo-albums/${album.slug}`} />)}
                </div>
            )}
        </PublicPage>
    );
}
