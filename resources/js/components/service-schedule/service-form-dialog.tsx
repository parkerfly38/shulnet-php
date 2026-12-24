import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';
import { useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { type FormEvent } from 'react';
import RuleFields from './rule-fields';
import { fromDraft, newDraft, type Service, toDraft } from './rules';

interface Props {
    /** Null for a new service. Mount this with a key, so each opening starts from the service's saved values. */
    service: Service | null;
    onClose: () => void;
}

export default function ServiceFormDialog({ service, onClose }: Readonly<Props>) {
    const { t } = useTranslation();
    const { data, setData, post, put, transform, processing, errors } = useForm({
        name: service?.name ?? '',
        location: service?.location ?? '',
        duration_minutes: service?.duration_minutes ? String(service.duration_minutes) : '',
        active: service?.active ?? true,
        rules: service?.rules.map(toDraft) ?? [newDraft()],
    });
    const err = (key: string) => (errors as Record<string, string | undefined>)[key];

    const submit = (e: FormEvent) => {
        e.preventDefault();
        transform((d) => ({ ...d, location: d.location || null, duration_minutes: d.duration_minutes || null, rules: d.rules.map(fromDraft) }));
        const options = { preserveScroll: true, onSuccess: onClose };
        if (service) put(`/admin/service-schedule/services/${service.id}`, options);
        else post('/admin/service-schedule/services', options);
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <form onSubmit={submit} className="space-y-4" noValidate>
                    <DialogHeader>
                        <DialogTitle>{service ? t('Edit service') : t('Add service')}</DialogTitle>
                        <DialogDescription>
                            {t('When a day fits several times, the most particular one is used: Rosh Chodesh over a weekday, for example.')}
                        </DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1 sm:col-span-2">
                            <Label htmlFor="service-name">{t('Name')}</Label>
                            <Input id="service-name" value={data.name} placeholder={t('e.g., Mincha')} onChange={(e) => setData('name', e.target.value)} />
                            {errors.name && <p className="text-sm text-destructive">{errors.name}</p>}
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="service-location">{t('Location (optional)')}</Label>
                            <Input id="service-location" value={data.location} onChange={(e) => setData('location', e.target.value)} />
                            {errors.location && <p className="text-sm text-destructive">{errors.location}</p>}
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="service-duration">{t('Length in minutes (optional)')}</Label>
                            <Input
                                id="service-duration"
                                type="number"
                                min="1"
                                value={data.duration_minutes}
                                onChange={(e) => setData('duration_minutes', e.target.value)}
                            />
                            {errors.duration_minutes && <p className="text-sm text-destructive">{errors.duration_minutes}</p>}
                        </div>
                    </div>

                    <div className="space-y-3">
                        <h3 className="text-sm font-semibold">{t('Times')}</h3>
                        {data.rules.map((rule, i) => (
                            <RuleFields
                                key={i}
                                id={`rule-${i}`}
                                rule={rule}
                                onChange={(changed) => setData('rules', data.rules.map((r, n) => (n === i ? changed : r)))}
                                onRemove={data.rules.length > 1 ? () => setData('rules', data.rules.filter((_, n) => n !== i)) : undefined}
                                error={(field) => err(`rules.${i}.${field}`)}
                            />
                        ))}
                        {err('rules') && <p className="text-sm text-destructive">{err('rules')}</p>}
                        <Button type="button" variant="outline" size="sm" onClick={() => setData('rules', [...data.rules, newDraft()])}>
                            <Plus className="h-4 w-4" aria-hidden />
                            {t('Add another time')}
                        </Button>
                    </div>

                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox checked={data.active} onCheckedChange={(on) => setData('active', on === true)} />
                        {t('Put this service on the schedule')}
                    </label>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            {t('Cancel')}
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {t('Save')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
