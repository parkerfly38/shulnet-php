import { router } from '@inertiajs/react';
import { useTranslation } from '@/hooks/use-translation';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';

interface Props {
    event: { id: number; title: string; series_id?: number | null } | null;
    onClose: () => void;
}

/** Confirms deleting an event. For a repeating event it asks whether to delete one event or the whole series. */
export default function DeleteEventDialog({ event, onClose }: Props) {
    const { t } = useTranslation();

    const destroy = (scope: 'this' | 'all') => {
        if (!event) return;
        router.delete(`/admin/events/${event.id}`, { data: { scope }, onFinish: onClose });
    };

    return (
        <Dialog open={!!event} onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{t('Delete event')}</DialogTitle>
                    <DialogDescription>
                        {event?.series_id
                            ? t('":name" repeats. Delete only this event, or every event in the series? Their registrations are deleted too.', { name: event?.title ?? '' })
                            : t('Delete ":name"? Its registrations are deleted too.', { name: event?.title ?? '' })}
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter className="gap-2">
                    <Button variant="outline" onClick={onClose}>
                        {t('Cancel')}
                    </Button>
                    {event?.series_id ? (
                        <>
                            <Button variant="destructive" onClick={() => destroy('this')}>
                                {t('This event only')}
                            </Button>
                            <Button variant="destructive" onClick={() => destroy('all')}>
                                {t('All events in the series')}
                            </Button>
                        </>
                    ) : (
                        <Button variant="destructive" onClick={() => destroy('this')}>
                            {t('Delete')}
                        </Button>
                    )}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
