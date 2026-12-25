import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { useTranslation } from '@/hooks/use-translation';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { type KeyboardEvent } from 'react';
import { type Photo } from './types';

interface Props {
    photos: Photo[];
    /** The open photo's place in the list, or null when closed. */
    index: number | null;
    onChange: (index: number | null) => void;
}

export default function Lightbox({ photos, index, onChange }: Readonly<Props>) {
    const { t, isRtl } = useTranslation();
    const photo = index === null ? null : photos[index];
    if (index === null || !photo) return null;

    const go = (step: number) => {
        if (photos[index + step]) onChange(index + step);
    };
    const onKeyDown = (e: KeyboardEvent) => {
        if (e.key === 'ArrowLeft') go(isRtl ? 1 : -1);
        if (e.key === 'ArrowRight') go(isRtl ? -1 : 1);
    };
    const label = t('Photo :number of :total', { number: index + 1, total: photos.length });
    const arrow = 'absolute top-1/2 -translate-y-1/2 rounded-full bg-black/60 p-2 text-white hover:bg-black/80 disabled:hidden';

    return (
        <Dialog open onOpenChange={(open) => !open && onChange(null)}>
            <DialogContent onKeyDown={onKeyDown} className="max-w-[96vw] gap-2 p-3 pt-12 sm:max-w-6xl">
                <DialogTitle className="sr-only">{photo.caption || label}</DialogTitle>
                <div className="relative flex items-center justify-center">
                    <img key={photo.id} src={photo.full} alt={photo.alt || label} width={photo.width ?? undefined} height={photo.height ?? undefined} className="h-auto max-h-[78vh] w-auto max-w-full rounded object-contain" />
                    <button type="button" className={`${arrow} start-2`} disabled={index === 0} onClick={() => go(-1)} aria-label={t('Previous photo')}>
                        <ChevronLeft className="h-6 w-6 rtl:rotate-180" />
                    </button>
                    <button type="button" className={`${arrow} end-2`} disabled={index === photos.length - 1} onClick={() => go(1)} aria-label={t('Next photo')}>
                        <ChevronRight className="h-6 w-6 rtl:rotate-180" />
                    </button>
                </div>
                <DialogDescription className="flex justify-between gap-4">
                    <span className="text-foreground">{photo.caption}</span>
                    <span className="shrink-0">{label}</span>
                </DialogDescription>
            </DialogContent>
        </Dialog>
    );
}
