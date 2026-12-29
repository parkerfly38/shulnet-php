import ChoiceFields, { type DirectoryChoices } from '@/components/member-directory/choice-fields';
import FlashMessages from '@/components/seating/flash-messages';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { type FormEvent } from 'react';

interface Props {
    enabled: boolean;
    defaults: DirectoryChoices;
    counts: { eligible: number; chosen: number };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Member Directory', href: '/admin/member-directory' },
];

export default function MemberDirectorySettings({ enabled, defaults, counts }: Readonly<Props>) {
    const { t } = useTranslation();
    const { data, setData, put, processing } = useForm({ enabled, defaults });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        put('/admin/member-directory', { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Member Directory')} />
            <div className="max-w-3xl space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold">{t('Member Directory')}</h1>
                        <p className="text-muted-foreground">{t('A list current members can search in the member portal. Each member chooses what to show.')}</p>
                    </div>
                    <Button variant="outline" asChild>
                        <a href="/admin/member-directory/print" target="_blank" rel="noreferrer">
                            <Printer className="h-4 w-4" aria-hidden />
                            {t('Print or save as PDF')}
                        </a>
                    </Button>
                </div>
                <FlashMessages />

                <form onSubmit={submit}>
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Directory settings')}</CardTitle>
                            <CardDescription>
                                {t('Former members, prospects, contacts, deceased members and anyone under 18 are never listed.')}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-5">
                            <label className="flex items-center gap-2 text-sm font-medium">
                                <Checkbox checked={data.enabled} onCheckedChange={(on) => setData('enabled', on === true)} />
                                {t('Open the directory to members')}
                            </label>
                            <div className="space-y-3">
                                <h2 className="text-sm font-medium">{t("Defaults for members who haven't chosen")}</h2>
                                <ChoiceFields choices={data.defaults} onChange={(choices) => setData('defaults', choices)} />
                                <p className="text-sm text-muted-foreground">
                                    {t(':chosen of :eligible members have saved choices. Changing the defaults affects only the others.', counts)}
                                </p>
                            </div>
                            <Button type="submit" disabled={processing}>
                                {t('Save Settings')}
                            </Button>
                        </CardContent>
                    </Card>
                </form>
                <p className="text-sm text-muted-foreground">{t("To choose for a member who has no login, open the member's page.")}</p>
            </div>
        </AppLayout>
    );
}
