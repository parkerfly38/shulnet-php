import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useTranslation } from '@/hooks/use-translation';
import { router } from '@inertiajs/react';
import { useState } from 'react';

export interface LibraryImage {
    id: number;
    name: string;
    url: string;
}

/** Picks images already in the asset library to copy into the album. */
export default function LibraryDialog({ albumId, images, limit, onClose }: Readonly<{ albumId: number; images: LibraryImage[] | undefined; limit: number; onClose: () => void }>) {
    const { t } = useTranslation();
    const [chosen, setChosen] = useState<number[]>([]);
    const [saving, setSaving] = useState(false);

    const toggle = (id: number) => setChosen(chosen.includes(id) ? chosen.filter((other) => other !== id) : [...chosen, id]);
    const add = () => router.post(`/admin/photo-albums/${albumId}/library`, { asset_ids: chosen }, {
        preserveScroll: true,
        onStart: () => setSaving(true),
        onFinish: () => setSaving(false),
        onSuccess: onClose,
    });

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>{t('Add from the asset library')}</DialogTitle>
                    <DialogDescription>{t('Images are copied into the album, up to :count at a time. The library keeps its own copy, which stays public.', { count: limit })}</DialogDescription>
                </DialogHeader>
                {images === undefined ? (
                    <p className="py-8 text-center text-muted-foreground">{t('Loading...')}</p>
                ) : images.length === 0 ? (
                    <p className="py-8 text-center text-muted-foreground">{t('The library has no photos.')}</p>
                ) : (
                    <div className="grid grid-cols-3 gap-2 sm:grid-cols-5">
                        {images.map((image) => (
                            <button
                                type="button"
                                key={image.id}
                                onClick={() => toggle(image.id)}
                                aria-pressed={chosen.includes(image.id)}
                                disabled={!chosen.includes(image.id) && chosen.length >= limit}
                                className="overflow-hidden rounded-lg border-2 border-transparent text-start disabled:opacity-40 aria-pressed:border-blue-600"
                            >
                                <img src={image.url} alt="" loading="lazy" className="aspect-square w-full bg-muted object-cover" />
                                <span className="block truncate p-1 text-xs">{image.name}</span>
                            </button>
                        ))}
                    </div>
                )}
                <DialogFooter>
                    <Button variant="outline" onClick={onClose}>{t('Cancel')}</Button>
                    <Button disabled={saving || chosen.length === 0} onClick={add}>{t('Add photos')}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
