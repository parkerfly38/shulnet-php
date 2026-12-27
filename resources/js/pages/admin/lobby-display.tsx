import AddressCard from '@/components/lobby-display/address-card';
import PanelPicker, { type PanelKey } from '@/components/lobby-display/panel-picker';
import FlashMessages from '@/components/seating/flash-messages';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface Props {
    settings: { enabled: boolean; layout: string; panels: PanelKey[]; seconds: number; locale: string };
    allPanels: PanelKey[];
    seconds: { min: number; max: number };
    ready: { zmanim: boolean; services: boolean };
    address: string | null;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Lobby Display', href: '/admin/lobby-display' },
];

export default function LobbyDisplaySettings({ settings, allPanels, seconds, ready, address }: Readonly<Props>) {
    const { t, locales } = useTranslation();
    const { data, setData, put, processing, errors } = useForm({ ...settings, seconds: String(settings.seconds) });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        put('/admin/lobby-display', { preserveScroll: true });
    };

    const layouts = [
        { value: 'rotate', label: t('One panel at a time') },
        { value: 'side', label: t("Today's zmanim at the side, the rest in turn") },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Lobby Display')} />
            <div className="max-w-3xl space-y-6 p-4">
                <div>
                    <h1 className="text-2xl font-bold">{t('Lobby Display')}</h1>
                    <p className="text-muted-foreground">{t('A full-screen page for a TV in the lobby. It updates itself every few minutes.')}</p>
                </div>
                <FlashMessages />
                {address && <AddressCard address={address} />}

                <form onSubmit={submit}>
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Display settings')}</CardTitle>
                            <CardDescription>{t('Changes reach screens that are already open within a few minutes.')}</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-5">
                            <label className="flex items-center gap-2 text-sm font-medium">
                                <Checkbox checked={data.enabled} onCheckedChange={(on) => setData('enabled', on === true)} />
                                {t('Turn on the lobby display')}
                            </label>

                            <div className="space-y-1">
                                <Label htmlFor="layout">{t('Layout')}</Label>
                                <Select value={data.layout} onValueChange={(value) => setData('layout', value)}>
                                    <SelectTrigger id="layout">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {layouts.map((layout) => (
                                            <SelectItem key={layout.value} value={layout.value}>
                                                {layout.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <PanelPicker all={allPanels} chosen={data.panels} ready={ready} onChange={(panels) => setData('panels', panels)} error={errors.panels} />

                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <Label htmlFor="seconds">{t('Seconds each panel stays up')}</Label>
                                    <Input
                                        id="seconds"
                                        type="number"
                                        min={seconds.min}
                                        max={seconds.max}
                                        required
                                        value={data.seconds}
                                        onChange={(e) => setData('seconds', e.target.value)}
                                    />
                                    {errors.seconds && <p className="text-sm text-destructive">{errors.seconds}</p>}
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="locale">{t('Language')}</Label>
                                    <Select value={data.locale} onValueChange={(value) => setData('locale', value)}>
                                        <SelectTrigger id="locale">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {locales.map((option) => (
                                                <SelectItem key={option.code} value={option.code}>
                                                    {option.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            </div>

                            <Button type="submit" disabled={processing}>
                                {t('Save Settings')}
                            </Button>
                        </CardContent>
                    </Card>
                </form>
            </div>
        </AppLayout>
    );
}
