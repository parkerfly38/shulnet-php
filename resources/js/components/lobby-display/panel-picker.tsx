import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { useTranslation } from '@/hooks/use-translation';
import { Link } from '@inertiajs/react';
import { ArrowDown, ArrowUp } from 'lucide-react';
import { useState } from 'react';

export type PanelKey = 'zmanim' | 'services' | 'yahrzeits' | 'announcements' | 'events' | 'campaigns';

interface Props {
    all: PanelKey[];
    chosen: PanelKey[];
    ready: { zmanim: boolean; services: boolean };
    onChange: (panels: PanelKey[]) => void;
    error?: string;
}

/** Which panels the screen shows, and in what order. */
export default function PanelPicker({ all, chosen, ready, onChange, error }: Readonly<Props>) {
    const { t } = useTranslation();
    // Panels that are off keep their place while the page is open.
    const [order, setOrder] = useState<PanelKey[]>([...chosen, ...all.filter((panel) => !chosen.includes(panel))]);

    const panels: Record<PanelKey, { label: string; help: string; setup?: { needed: boolean; href: string; label: string } }> = {
        zmanim: {
            label: t("Today's zmanim"),
            help: t('Zmanim, candle lighting and havdalah.'),
            setup: { needed: !ready.zmanim, href: '/admin/settings#site_latitude', label: t('Enter the latitude and longitude first') },
        },
        services: {
            label: t('Service times'),
            help: t('The next seven days of the service schedule.'),
            setup: { needed: !ready.services, href: '/admin/service-schedule', label: t('Set up the service schedule first') },
        },
        yahrzeits: { label: t("This week's yahrzeits"), help: t('Names and dates for the next seven days.') },
        announcements: { label: t('Announcements'), help: t('Active banners whose audience is everyone.') },
        events: { label: t('Upcoming Events'), help: t('The next events on public calendars.') },
        campaigns: { label: t('Campaign progress'), help: t('Active fundraising campaigns that have a public page.') },
    };

    const toggle = (panel: PanelKey, on: boolean) => onChange(order.filter((p) => (p === panel ? on : chosen.includes(p))));

    const move = (from: number, to: number) => {
        const next = [...order];
        [next[from], next[to]] = [next[to], next[from]];
        setOrder(next);
        onChange(next.filter((p) => chosen.includes(p)));
    };

    return (
        <fieldset className="space-y-2">
            <legend className="text-sm font-medium">{t('Panels')}</legend>
            <p className="text-sm text-muted-foreground">{t('A panel with nothing to show is skipped.')}</p>
            <ul className="divide-y rounded-md border">
                {order.map((key, i) => {
                    const { label, help, setup } = panels[key];
                    return (
                        <li key={key} className="flex items-center gap-3 p-3">
                            <Checkbox id={`panel-${key}`} checked={chosen.includes(key)} onCheckedChange={(on) => toggle(key, on === true)} />
                            <div className="min-w-0 flex-1 text-sm">
                                <label htmlFor={`panel-${key}`} className="font-medium">
                                    {label}
                                </label>
                                <p className="text-muted-foreground">{help}</p>
                                {setup?.needed && (
                                    <Link href={setup.href} className="text-blue-600 hover:underline dark:text-blue-400">
                                        {setup.label}
                                    </Link>
                                )}
                            </div>
                            <Button type="button" variant="ghost" size="icon" disabled={i === 0} onClick={() => move(i, i - 1)} aria-label={t('Move :name up', { name: label })}>
                                <ArrowUp className="h-4 w-4" aria-hidden />
                            </Button>
                            <Button type="button" variant="ghost" size="icon" disabled={i === order.length - 1} onClick={() => move(i, i + 1)} aria-label={t('Move :name down', { name: label })}>
                                <ArrowDown className="h-4 w-4" aria-hidden />
                            </Button>
                        </li>
                    );
                })}
            </ul>
            {error && <p className="text-sm text-destructive">{error}</p>}
        </fieldset>
    );
}
