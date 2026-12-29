import FlashMessages from '@/components/seating/flash-messages';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface Module {
    key: string;
    label: string;
    description: string;
    group: string;
    enabled: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Settings', href: '/admin/settings' },
    { title: 'Modules', href: '/admin/modules' },
];

export default function Modules({ modules }: Readonly<{ modules: Module[] }>) {
    const { t } = useTranslation();
    const { data, setData, put, processing, errors } = useForm({
        enabled: modules.filter((module) => module.enabled).map((module) => module.key),
    });
    const groups = [...new Set(modules.map((module) => module.group))];

    const toggle = (key: string, on: boolean) => setData('enabled', on ? [...data.enabled, key] : data.enabled.filter((other) => other !== key));

    const submit = (e: FormEvent) => {
        e.preventDefault();
        // Pages the menu links have already prefetched still carry the old choices.
        put('/admin/modules', { preserveScroll: true, onSuccess: () => router.flushAll() });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Modules')} />
            <div className="max-w-5xl space-y-6 p-4">
                <div>
                    <h1 className="text-2xl font-bold">{t('Modules')}</h1>
                    <p className="text-muted-foreground">
                        {t('Choose which modules appear in the menus and on the dashboards, for the office and for members. Turning one off only hides it: its records are kept, and automatic emails and billing keep running.')}
                    </p>
                </div>
                <FlashMessages />

                <form onSubmit={submit} className="space-y-6">
                    {groups.map((group) => (
                        <Card key={group}>
                            <CardHeader>
                                <CardTitle>{t(group)}</CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-4 sm:grid-cols-2">
                                {modules
                                    .filter((module) => module.group === group)
                                    .map((module) => (
                                        <label key={module.key} className="flex items-start gap-3">
                                            <Checkbox
                                                className="mt-0.5"
                                                checked={data.enabled.includes(module.key)}
                                                onCheckedChange={(on) => toggle(module.key, on === true)}
                                            />
                                            <span>
                                                <span className="block text-sm font-medium">{t(module.label)}</span>
                                                <span className="block text-sm text-muted-foreground">{t(module.description)}</span>
                                            </span>
                                        </label>
                                    ))}
                            </CardContent>
                        </Card>
                    ))}
                    {errors.enabled && <p className="text-sm text-destructive">{errors.enabled}</p>}
                    <Button type="submit" disabled={processing}>
                        {t('Save Settings')}
                    </Button>
                </form>
            </div>
        </AppLayout>
    );
}
