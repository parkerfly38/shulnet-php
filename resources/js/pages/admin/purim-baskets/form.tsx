import PeoplePicker from '@/components/purim-baskets/people-picker';
import { type Campaign, type Person } from '@/components/purim-baskets/types';
import { type GlAccount } from '@/components/sign-ups/types';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { type FormEvent, type ReactNode } from 'react';

interface Props {
    campaign: (Campaign & { is_open: boolean; description: string | null; greeting: string | null; gl_account_id: number | null; left_out: number[] }) | null;
    pricesLocked: boolean;
    people: Person[];
    glAccounts: GlAccount[];
}

export default function PurimBasketsForm({ campaign, pricesLocked, people, glAccounts }: Readonly<Props>) {
    const { t } = useTranslation();
    const { data, setData, post, put, processing, errors } = useForm({
        name: campaign?.name ?? '',
        description: campaign?.description ?? '',
        greeting: campaign?.greeting ?? '',
        closes_on: campaign?.closes_on ?? '',
        price: campaign?.price ?? '',
        all_price: campaign?.all_price ?? '',
        gl_account_id: campaign?.gl_account_id ?? null,
        left_out: campaign?.left_out ?? [],
        is_open: campaign?.is_open ?? false,
    });

    const back = campaign ? `/admin/purim-baskets/${campaign.id}` : '/admin/purim-baskets';
    const title = campaign ? 'Edit Basket Campaign' : 'New Basket Campaign';
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Dashboard', href: '/dashboard' },
        { title: 'Purim Baskets', href: '/admin/purim-baskets' },
        { title, href: campaign ? `${back}/edit` : '/admin/purim-baskets/create' },
    ];

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (campaign) put(back);
        else post(back);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t(title)} />
            <form onSubmit={submit} className="max-w-3xl space-y-4 p-4">
                <h1 className="text-3xl font-bold tracking-tight">{t(title)}</h1>

                <Card>
                    <CardContent className="space-y-4 pt-6">
                        <Field id="name" label={t('Name')} error={errors.name}>
                            <Input id="name" required maxLength={255} value={data.name} onChange={(e) => setData('name', e.target.value)} />
                        </Field>
                        <Field id="description" label={t('Description for members (optional)')} error={errors.description}>
                            <Textarea id="description" value={data.description} onChange={(e) => setData('description', e.target.value)} />
                        </Field>
                        <Field id="closes_on" label={t('Last day to order')} error={errors.closes_on}>
                            <Input id="closes_on" type="date" required className="w-48" value={data.closes_on} onChange={(e) => setData('closes_on', e.target.value)} />
                        </Field>
                        <Field id="greeting" label={t('Greeting on the cards (optional)')} hint={t('Blank prints "Happy Purim!"')} error={errors.greeting}>
                            <Input id="greeting" maxLength={100} value={data.greeting} onChange={(e) => setData('greeting', e.target.value)} />
                        </Field>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Price')}</CardTitle>
                        {pricesLocked && <CardDescription>{t("Prices can't change once someone has ordered.")}</CardDescription>}
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <Field id="price" label={t('Price for each recipient')} error={errors.price}>
                            <Input id="price" type="number" required min="0.01" step="0.01" className="w-36" disabled={pricesLocked} value={data.price} onChange={(e) => setData('price', e.target.value)} />
                        </Field>
                        <Field id="all_price" label={t('Price for sending to everyone (optional)')} hint={t('Also the most any order costs, including baskets sent in return. Leave blank for no limit.')} error={errors.all_price}>
                            <Input id="all_price" type="number" min="0.01" step="0.01" className="w-36" disabled={pricesLocked} value={data.all_price} onChange={(e) => setData('all_price', e.target.value)} />
                        </Field>
                        <Field id="gl_account_id" label={t('GL account')} error={errors.gl_account_id}>
                            <Select value={data.gl_account_id ? String(data.gl_account_id) : ''} onValueChange={(id) => setData('gl_account_id', Number(id))}>
                                <SelectTrigger id="gl_account_id"><SelectValue placeholder={t('Choose an account')} /></SelectTrigger>
                                <SelectContent>
                                    {glAccounts.map((account) => <SelectItem key={account.id} value={String(account.id)}>{account.account_code} - {account.account_name}</SelectItem>)}
                                </SelectContent>
                            </Select>
                        </Field>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Leave out')}</CardTitle>
                        <CardDescription>
                            {t('Every current adult member can get a basket. Tick anyone who should not, such as a mourner, or one of a couple who share a basket.')}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <PeoplePicker people={people} value={data.left_out} onChange={(ids) => setData('left_out', ids)} label={t('Leave out')} />
                    </CardContent>
                </Card>

                <label className="flex items-center gap-2 text-sm font-medium">
                    <Checkbox checked={data.is_open} onCheckedChange={(on) => setData('is_open', on === true)} />
                    {t('Open to members in the member portal')}
                </label>

                <div className="flex gap-2">
                    <Button type="submit" disabled={processing}>{t('Save')}</Button>
                    <Button asChild variant="outline"><Link href={back}>{t('Cancel')}</Link></Button>
                </div>
            </form>
        </AppLayout>
    );
}

function Field({ id, label, hint, error, children }: Readonly<{ id: string; label: string; hint?: string; error?: string; children: ReactNode }>) {
    return (
        <div className="space-y-1">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
            {error && <p className="text-sm text-red-600">{error}</p>}
        </div>
    );
}
