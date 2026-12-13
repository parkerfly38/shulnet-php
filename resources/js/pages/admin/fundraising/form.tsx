import { FormEvent } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { useTranslation } from '@/hooks/use-translation';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Checkbox } from '@/components/ui/checkbox';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Plus, Trash2 } from 'lucide-react';
import { type BreadcrumbItem } from '@/types';

interface GiftLevel {
    name: string;
    amount: number | string;
    description: string | null;
}

interface CampaignForm {
    id?: number;
    name: string;
    slug: string;
    description: string | null;
    goal_amount: number | string;
    starts_on: string | null;
    ends_on: string | null;
    status: string;
    gl_account_id: number | null;
    compare_campaign_id: number | null;
    is_public: boolean;
    show_donor_wall: boolean;
    thank_you_message: string | null;
    gift_levels: GiftLevel[];
}

interface Props {
    campaign: CampaignForm;
    glAccounts: { id: number; account_code: string; account_name: string }[];
    otherCampaigns: { id: number; name: string }[];
}

const NONE = 'none';

export default function FundraisingForm({ campaign, glAccounts, otherCampaigns }: Props) {
    const { t } = useTranslation();
    const editing = Boolean(campaign.id);
    const { data, setData, post, put, processing, errors } = useForm<CampaignForm>({
        ...campaign,
        description: campaign.description ?? '',
        thank_you_message: campaign.thank_you_message ?? '',
        starts_on: campaign.starts_on ?? '',
        ends_on: campaign.ends_on ?? '',
    });
    const err = errors as Record<string, string | undefined>;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Fundraising', href: '/admin/fundraising' },
        ...(editing ? [{ title: campaign.name, href: `/admin/fundraising/${campaign.id}` }] : []),
        { title: editing ? 'Edit' : 'New Campaign', href: '#' },
    ];

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (editing) {
            put(`/admin/fundraising/${campaign.id}`);
        } else {
            post('/admin/fundraising');
        }
    };

    const setLevel = (i: number, patch: Partial<GiftLevel>) =>
        setData('gift_levels', data.gift_levels.map((l, idx) => (idx === i ? { ...l, ...patch } : l)));

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={editing ? t('Edit Campaign') : t('New Campaign')} />
            <form onSubmit={submit} className="mx-auto flex w-full max-w-4xl flex-col gap-4 p-4">
                <h1 className="text-3xl font-bold tracking-tight">{editing ? t('Edit Campaign') : t('New Campaign')}</h1>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Campaign')}</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <div className="space-y-1">
                            <Label htmlFor="name">{t('Name')}</Label>
                            <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} placeholder={t('e.g. 5787 Kol Nidre Appeal')} />
                            {err.name && <p className="text-sm text-red-600">{err.name}</p>}
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="description">{t('Description')}</Label>
                            <Textarea id="description" rows={4} value={data.description ?? ''} onChange={(e) => setData('description', e.target.value)} />
                            <p className="text-sm text-muted-foreground">{t('Shown on the public giving page.')}</p>
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1">
                                <Label htmlFor="goal">{t('Goal')}</Label>
                                <Input id="goal" type="number" min="0" step="1" value={data.goal_amount} onChange={(e) => setData('goal_amount', e.target.value)} />
                                {err.goal_amount && <p className="text-sm text-red-600">{err.goal_amount}</p>}
                            </div>
                            <div className="space-y-1">
                                <Label>{t('Status')}</Label>
                                <Select value={data.status} onValueChange={(v) => setData('status', v)}>
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="draft">{t('Draft (not open yet)')}</SelectItem>
                                        <SelectItem value="active">{t('Active (accepting gifts)')}</SelectItem>
                                        <SelectItem value="closed">{t('Closed')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="starts_on">{t('Starts')}</Label>
                                <Input id="starts_on" type="date" value={data.starts_on ?? ''} onChange={(e) => setData('starts_on', e.target.value)} />
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="ends_on">{t('Ends')}</Label>
                                <Input id="ends_on" type="date" value={data.ends_on ?? ''} onChange={(e) => setData('ends_on', e.target.value)} />
                                {err.ends_on && <p className="text-sm text-red-600">{err.ends_on}</p>}
                            </div>
                            <div className="space-y-1">
                                <Label>{t('Fund (GL account)')}</Label>
                                <Select value={data.gl_account_id ? String(data.gl_account_id) : NONE} onValueChange={(v) => setData('gl_account_id', v === NONE ? null : Number(v))}>
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value={NONE}>{t('None')}</SelectItem>
                                        {glAccounts.map((a) => (
                                            <SelectItem key={a.id} value={String(a.id)}>
                                                {a.account_code} - {a.account_name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <p className="text-sm text-muted-foreground">{t('Pledge invoices post to this account in the GL batch.')}</p>
                            </div>
                            <div className="space-y-1">
                                <Label>{t('Compare with')}</Label>
                                <Select
                                    value={data.compare_campaign_id ? String(data.compare_campaign_id) : NONE}
                                    onValueChange={(v) => setData('compare_campaign_id', v === NONE ? null : Number(v))}
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value={NONE}>{t('None')}</SelectItem>
                                        {otherCampaigns.map((c) => (
                                            <SelectItem key={c.id} value={String(c.id)}>
                                                {c.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <p className="text-sm text-muted-foreground">{t("Usually last year's campaign. Used for lapsed donors and year-over-year reports.")}</p>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Gift levels')}</CardTitle>
                        <CardDescription>{t('Suggested amounts on the giving page, and the tiers donors are recognized at.')}</CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {data.gift_levels.map((level, i) => (
                            <div key={i} className="grid items-start gap-2 sm:grid-cols-[1fr_140px_2fr_auto]">
                                <Input placeholder={t('Name')} value={level.name} onChange={(e) => setLevel(i, { name: e.target.value })} aria-label={t('Level name')} />
                                <Input type="number" min="1" placeholder={t('Amount')} value={level.amount} onChange={(e) => setLevel(i, { amount: e.target.value })} aria-label={t('Level amount')} />
                                <Input placeholder={t('Description (optional)')} value={level.description ?? ''} onChange={(e) => setLevel(i, { description: e.target.value })} />
                                <Button type="button" variant="outline" size="icon" onClick={() => setData('gift_levels', data.gift_levels.filter((_, idx) => idx !== i))} aria-label={t('Remove level')}>
                                    <Trash2 className="h-4 w-4" />
                                </Button>
                                {(err[`gift_levels.${i}.name`] || err[`gift_levels.${i}.amount`]) && (
                                    <p className="text-sm text-red-600 sm:col-span-4">{err[`gift_levels.${i}.name`] ?? err[`gift_levels.${i}.amount`]}</p>
                                )}
                            </div>
                        ))}
                        <Button type="button" variant="outline" onClick={() => setData('gift_levels', [...data.gift_levels, { name: '', amount: '', description: null }])}>
                            <Plus className="me-2 h-4 w-4" />
                            {t('Add level')}
                        </Button>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Public page and thank-yous')}</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <label className="flex items-start gap-2">
                            <Checkbox checked={data.is_public} onCheckedChange={(c) => setData('is_public', c === true)} />
                            <span>
                                <span className="font-medium">{t('Public giving page')}</span>
                                <span className="block text-sm text-muted-foreground">{t('Anyone with the link can see progress and give online.')}</span>
                            </span>
                        </label>
                        <label className="flex items-start gap-2">
                            <Checkbox checked={data.show_donor_wall} onCheckedChange={(c) => setData('show_donor_wall', c === true)} />
                            <span>
                                <span className="font-medium">{t('Show donor wall')}</span>
                                <span className="block text-sm text-muted-foreground">{t('Lists donor names by gift level on the public page. Anonymous donors are counted, not named.')}</span>
                            </span>
                        </label>
                        <div className="space-y-1">
                            <Label htmlFor="slug">{t('Page address')}</Label>
                            <div className="flex items-center gap-1 text-sm text-muted-foreground">
                                <span>/give/</span>
                                <Input id="slug" className="max-w-xs" value={data.slug} onChange={(e) => setData('slug', e.target.value)} placeholder={t('made from the name')} />
                            </div>
                            {err.slug && <p className="text-sm text-red-600">{err.slug}</p>}
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="thank_you_message">{t('Thank-you message')}</Label>
                            <Textarea id="thank_you_message" rows={3} value={data.thank_you_message ?? ''} onChange={(e) => setData('thank_you_message', e.target.value)} />
                            <p className="text-sm text-muted-foreground">{t('Added to every thank-you letter for this campaign.')}</p>
                        </div>
                    </CardContent>
                </Card>

                <div className="flex justify-end gap-2">
                    <Link href={editing ? `/admin/fundraising/${campaign.id}` : '/admin/fundraising'}>
                        <Button type="button" variant="outline">
                            {t('Cancel')}
                        </Button>
                    </Link>
                    <Button type="submit" disabled={processing}>
                        {editing ? t('Save Changes') : t('Create Campaign')}
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
