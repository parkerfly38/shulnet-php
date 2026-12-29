import Lightbox from '@/components/photo-albums/lightbox';
import PublicPage from '@/components/photo-albums/public-page';
import { type Album, type Photo } from '@/components/photo-albums/types';
import { useTranslation } from '@/hooks/use-translation';
import { Head, Link } from '@inertiajs/react';
import { ChevronLeft, Lock } from 'lucide-react';
import { useState } from 'react';

/** The photo named in the address, which an embedded album links to. */
function photoFromAddress(photos: Photo[]): number | null {
    const id = typeof window === 'undefined' ? null : new URLSearchParams(window.location.search).get('photo');
    const index = photos.findIndex((photo) => String(photo.id) === id);
    return index === -1 ? null : index;
}

export default function PublicPhotoAlbum({ album, photos }: Readonly<{ album: Album; photos: Photo[] }>) {
    const { t } = useTranslation();
    const [open, setOpen] = useState<number | null>(() => photoFromAddress(photos));

    return (
        <PublicPage>
            <Head title={album.title} />
            <div>
                <Link href="/photo-albums" className="inline-flex items-center gap-1 text-sm text-blue-700 hover:underline dark:text-blue-400">
                    <ChevronLeft className="h-4 w-4 rtl:rotate-180" />{t('All albums')}
                </Link>
                <h1 className="mt-2 text-4xl font-bold tracking-tight">{album.title}</h1>
                {album.members_only && <p className="mt-2 inline-flex items-center gap-1 text-sm text-muted-foreground"><Lock className="h-4 w-4" />{t('Members only')}</p>}
                {!album.is_published && <p className="mt-2 text-sm text-amber-700">{t('Only staff can see this album until it is published.')}</p>}
                {album.description && <p className="mt-2 max-w-3xl whitespace-pre-line text-lg text-muted-foreground">{album.description}</p>}
            </div>
            {photos.length === 0 ? (
                <p className="text-muted-foreground">{t('No photos yet.')}</p>
            ) : (
                <div className="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4">
                    {photos.map((photo, index) => (
                        <button type="button" key={photo.id} onClick={() => setOpen(index)} className="overflow-hidden rounded-lg bg-muted focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:outline-none">
                            <img src={photo.thumb} alt={photo.alt || t('Photo :number of :total', { number: index + 1, total: photos.length })} loading="lazy" className="aspect-square w-full object-cover transition hover:scale-105" />
                        </button>
                    ))}
                </div>
            )}
            <Lightbox photos={photos} index={open} onChange={setOpen} />
        </PublicPage>
    );
}
