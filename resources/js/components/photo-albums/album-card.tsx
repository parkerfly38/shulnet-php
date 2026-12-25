import { useTranslation } from '@/hooks/use-translation';
import { Link } from '@inertiajs/react';
import { Images, Lock } from 'lucide-react';
import { type ReactNode } from 'react';
import { type ListedAlbum } from './types';

export default function AlbumCard({ album, href, children }: Readonly<{ album: ListedAlbum; href: string; children?: ReactNode }>) {
    const { t } = useTranslation();

    return (
        <Link href={href} className="block overflow-hidden rounded-xl border bg-card shadow-sm transition hover:border-blue-400 hover:shadow">
            <div className="flex aspect-[4/3] items-center justify-center bg-muted">
                {album.cover ? <img src={album.cover} alt="" loading="lazy" className="h-full w-full object-cover" /> : <Images className="h-10 w-10 text-muted-foreground" />}
            </div>
            <div className="space-y-1 p-4">
                <h2 className="text-lg font-semibold">{album.title}</h2>
                <p className="text-sm text-muted-foreground">{t('Photos: :count', { count: album.photos_count })}</p>
                <div className="flex flex-wrap gap-2 text-xs">
                    {album.members_only && (
                        <span className="inline-flex items-center gap-1 rounded-full border px-2 py-0.5"><Lock className="h-3 w-3" />{t('Members only')}</span>
                    )}
                    {children}
                </div>
            </div>
        </Link>
    );
}
