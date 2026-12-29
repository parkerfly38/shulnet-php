import { useMemo, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { useTranslation } from '@/hooks/use-translation';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Checkbox } from '@/components/ui/checkbox';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import FlashMessages from '@/components/seating/flash-messages';
import { METHOD_LABELS, ProgressBar, SCHEDULE_LABELS, StatCard, StatusBadge, useMoney } from '@/components/fundraising/shared';
import { EditGiftDialog, GiftDialog, GiftRow, PledgeDialog, PledgePaymentDialog, PledgeRow } from '@/components/fundraising/dialogs';
import { Copy, Download, Edit, ExternalLink, Mail, Plus, Printer, Trash2 } from 'lucide-react';
import { type BreadcrumbItem } from '@/types';

interface Campaign {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    goal_amount: number;
    starts_on: string | null;
    ends_on: string | null;
    status: string;
    gl_account: string | null;
    compare_campaign: string | null;
    is_public: boolean;
    show_donor_wall: boolean;
    accepting_gifts: boolean;
    gift_levels: { id: number; name: string; amount: number }[];
}

interface Summary {
    goal: number;
    raised: number;
    pledged: number;
    committed: number;
    outstanding: number;
    percent_of_goal: number | null;
    committed_percent_of_goal: number | null;
    donor_count: number;
    pledge_count: number;
    gift_count: number;
    average_gift: number;
    participation_rate: number | null;
    member_donors: number;
    eligible_members: number;
    unthanked_gifts: number;
    by_level: { level: string; amount: number; donors: number; committed: number }[];
    by_method: { method: string; count: number; amount: number }[];
}

interface DonorRow {
    key: string;
    member_id: number | null;
    donor_id: number | null;
    name: string;
    email: string | null;
    is_anonymous: boolean;
    pledged: number;
    paid: number;
    committed: number;
    balance: number;
    level: string | null;
    last_gift_on: string | null;
    unthanked: number;
    dedications: string[];
}

interface AgingRow {
    pledge_id: number;
    name: string;
    email: string | null;
    pledged: number;
    paid: number;
    buckets: Record<string, number>;
    overdue: number;
}

interface Comparison {
    previous: { id: number; name: string };
    rows: { metric: string; current: number | null; previous: number | null; change: number | null }[];
    retained_donors: number;
    retention_rate: number | null;
    new_donors: number;
}

interface Appeal {
    id: number;
    subject: string;
    audience: string;
    sent_count: number;
    sent_at: string | null;
    sender: { name: string } | null;
}

interface Props {
    campaign: Campaign;
    summary: Summary;
    donors: DonorRow[];
    pledges: PledgeRow[];
    gifts: GiftRow[];
    notYetGiven: { id: number; first_name: string; last_name: string; email: string | null; phone1: string | null }[];
    lapsed: DonorRow[];
    comparison: Comparison | null;
    aging: { totals: Record<string, number>; rows: AgingRow[] };
    appeals: Appeal[];
    giveUrl: string;
    widgetUrl: string;
    onlinePayments: boolean;
    tab: string;
}

const AUDIENCES: Record<string, string> = {
    all_members: 'All current members',
    not_given: "Members who haven't given yet",
    lapsed: 'Lapsed donors (gave to the comparison campaign, not this one)',
    open_pledges: 'Donors with a pledge balance',
};

const AGING_LABELS: Record<string, string> = { current: 'Not yet due', '1_30': '1–30 days', '31_60': '31–60 days', '61_90': '61–90 days', over_90: 'Over 90 days' };

const METRIC_LABELS: Record<string, string> = {
    goal: 'Goal',
    raised: 'Received',
    committed: 'Committed',
    donor_count: 'Donors',
    average_gift: 'Average commitment',
    participation_rate: 'Member participation',
};

function openPrint(url: string, params: Record<string, string | number | boolean | (string | number)[]>) {
    const q = new URLSearchParams();
    Object.entries(params).forEach(([k, v]) => {
        if (Array.isArray(v)) v.forEach((x) => q.append(`${k}[]`, String(x)));
        else q.append(k, String(v));
    });
    window.open(`${url}?${q.toString()}`, '_blank');
}

export default function FundraisingShow(props: Props) {
    const { campaign, summary, donors, pledges, gifts, notYetGiven, lapsed, comparison, aging, appeals, giveUrl, widgetUrl, onlinePayments } = props;
    const { t } = useTranslation();
    const money = useMoney();
    const [tab, setTab] = useState(props.tab);
    const [pledgeOpen, setPledgeOpen] = useState(false);
    const [giftOpen, setGiftOpen] = useState(false);
    const [payingPledge, setPayingPledge] = useState<PledgeRow | null>(null);
    const [editingGift, setEditingGift] = useState<GiftRow | null>(null);
    const [donorSearch, setDonorSearch] = useState('');
    const [selectedGifts, setSelectedGifts] = useState<number[]>([]);
    const [selectedPledges, setSelectedPledges] = useState<number[]>([]);
    const [copied, setCopied] = useState('');

    const base = `/admin/fundraising/${campaign.id}`;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Fundraising', href: '/admin/fundraising' },
        { title: campaign.name, href: base },
    ];

    const filteredDonors = useMemo(() => {
        const q = donorSearch.trim().toLowerCase();
        return q ? donors.filter((d) => d.name.toLowerCase().includes(q) || (d.email ?? '').toLowerCase().includes(q)) : donors;
    }, [donors, donorSearch]);

    const copy = (text: string, label: string) => {
        navigator.clipboard?.writeText(text);
        setCopied(label);
        window.setTimeout(() => setCopied(''), 1500);
    };

    const toggle = (list: number[], set: (v: number[]) => void, id: number) => set(list.includes(id) ? list.filter((x) => x !== id) : [...list, id]);
    const post = (url: string, data: Record<string, unknown> = {}, confirmText?: string) => {
        if (confirmText && !window.confirm(confirmText)) return;
        router.post(url, data as never, { preserveScroll: true });
    };

    const embedCode = `<iframe src="${widgetUrl}" width="340" height="190" style="border:0" title="${campaign.name}"></iframe>`;
    const overdueCount = aging.rows.filter((r) => r.overdue > 0).length;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={campaign.name} />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div className="flex items-center gap-3">
                            <h1 className="text-3xl font-bold tracking-tight">{campaign.name}</h1>
                            <StatusBadge status={campaign.status} />
                        </div>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {[campaign.starts_on, campaign.ends_on].filter(Boolean).join(' – ')}
                            {campaign.gl_account ? ` · ${t('Fund')}: ${campaign.gl_account}` : ''}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button onClick={() => setPledgeOpen(true)}>
                            <Plus className="me-2 h-4 w-4" />
                            {t('New pledge')}
                        </Button>
                        <Button variant="outline" onClick={() => setGiftOpen(true)}>
                            <Plus className="me-2 h-4 w-4" />
                            {t('Record gift')}
                        </Button>
                        <Link href={`${base}/edit`}>
                            <Button variant="outline">
                                <Edit className="me-2 h-4 w-4" />
                                {t('Edit')}
                            </Button>
                        </Link>
                    </div>
                </div>

                <FlashMessages />

                <Card>
                    <CardContent className="pt-6">
                        <div className="flex flex-wrap items-end justify-between gap-2">
                            <div>
                                <div className="text-sm text-muted-foreground">{t('Committed (pledges plus gifts)')}</div>
                                <div className="text-3xl font-bold text-blue-700 dark:text-blue-400">{money(summary.committed)}</div>
                            </div>
                            {summary.goal > 0 && (
                                <div className="text-end text-sm text-muted-foreground">
                                    {t(':percent% of :goal goal', { percent: summary.committed_percent_of_goal ?? 0, goal: money(summary.goal) })}
                                    <br />
                                    {t(':amount received so far', { amount: money(summary.raised) })}
                                </div>
                            )}
                        </div>
                        {summary.goal > 0 && (
                            <div className="relative mt-3">
                                <ProgressBar value={summary.committed} goal={summary.goal} className="bg-blue-100 dark:bg-blue-950" />
                                <div className="absolute inset-y-0 start-0 rounded-full bg-green-600/80" style={{ width: `${Math.min(100, (summary.raised / summary.goal) * 100)}%` }} />
                            </div>
                        )}
                        {summary.goal > 0 && (
                            <div className="mt-2 flex gap-4 text-xs text-muted-foreground">
                                <span className="flex items-center gap-1"><span className="inline-block h-2 w-2 rounded-full bg-green-600" />{t('Received')}</span>
                                <span className="flex items-center gap-1"><span className="inline-block h-2 w-2 rounded-full bg-blue-600" />{t('Pledged, not yet paid')}</span>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Tabs value={tab} onValueChange={setTab}>
                    <TabsList className="flex-wrap">
                        <TabsTrigger value="overview">{t('Overview')}</TabsTrigger>
                        <TabsTrigger value="donors">{t('Donors')} ({donors.length})</TabsTrigger>
                        <TabsTrigger value="pledges">{t('Pledges')} ({pledges.length})</TabsTrigger>
                        <TabsTrigger value="gifts">{t('Gifts')} ({gifts.length})</TabsTrigger>
                        <TabsTrigger value="outreach">{t('Outreach')}</TabsTrigger>
                        <TabsTrigger value="reports">{t('Reports')}</TabsTrigger>
                    </TabsList>

                    {/* Overview */}
                    <TabsContent value="overview" className="space-y-4">
                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            <StatCard label={t('Pledged')} value={money(summary.pledged)} hint={t(summary.pledge_count === 1 ? ':count pledge' : ':count pledges', { count: summary.pledge_count })} />
                            <StatCard label={t('Still owed on pledges')} value={money(summary.outstanding)} hint={overdueCount ? t(':count past due', { count: overdueCount }) : undefined} />
                            <StatCard label={t('Donors')} value={String(summary.donor_count)} hint={t('Average :amount', { amount: money(summary.average_gift) })} />
                            <StatCard
                                label={t('Member participation')}
                                value={summary.participation_rate === null ? '—' : `${summary.participation_rate}%`}
                                hint={t(':given of :total members', { given: summary.member_donors, total: summary.eligible_members })}
                            />
                        </div>

                        <div className="grid gap-4 lg:grid-cols-2">
                            <Card>
                                <CardHeader>
                                    <CardTitle>{t('By gift level')}</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="border-b text-muted-foreground">
                                                <th className="py-2 text-start font-medium">{t('Level')}</th>
                                                <th className="py-2 text-end font-medium">{t('Donors')}</th>
                                                <th className="py-2 text-end font-medium">{t('Committed')}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {summary.by_level.map((l) => (
                                                <tr key={l.level} className="border-b last:border-0">
                                                    <td className="py-2">
                                                        {t(l.level)} {l.amount > 0 && <span className="text-muted-foreground">({money(l.amount)}+)</span>}
                                                    </td>
                                                    <td className="py-2 text-end">{l.donors}</td>
                                                    <td className="py-2 text-end">{money(l.committed)}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader>
                                    <CardTitle>{t('Public giving page')}</CardTitle>
                                    <CardDescription>
                                        {campaign.is_public
                                            ? campaign.accepting_gifts
                                                ? onlinePayments
                                                    ? t('Open. Visitors can give online.')
                                                    : t('Open, but online payments are not set up, so visitors can only see progress.')
                                                : t('Visible, but not accepting gifts (check status and dates).')
                                            : t('Off. Turn it on in Edit to share a link.')}
                                    </CardDescription>
                                </CardHeader>
                                {campaign.is_public && (
                                    <CardContent className="space-y-3">
                                        <div className="flex gap-2">
                                            <Input readOnly value={giveUrl} aria-label={t('Giving page link')} />
                                            <Button variant="outline" size="icon" onClick={() => copy(giveUrl, 'link')} aria-label={t('Copy link')}>
                                                <Copy className="h-4 w-4" />
                                            </Button>
                                            <a href={giveUrl} target="_blank" rel="noreferrer">
                                                <Button variant="outline" size="icon" aria-label={t('Open page')}>
                                                    <ExternalLink className="h-4 w-4" />
                                                </Button>
                                            </a>
                                        </div>
                                        <div className="space-y-1">
                                            <Label>{t('Thermometer for your website')}</Label>
                                            <div className="flex gap-2">
                                                <Input readOnly value={embedCode} className="font-mono text-xs" aria-label={t('Embed code')} />
                                                <Button variant="outline" size="icon" onClick={() => copy(embedCode, 'embed')} aria-label={t('Copy embed code')}>
                                                    <Copy className="h-4 w-4" />
                                                </Button>
                                            </div>
                                            <p className="text-xs text-muted-foreground">{t('Paste into any web page, including pages built in Website Content.')}</p>
                                        </div>
                                        {copied && <p className="text-sm text-green-700">{t('Copied.')}</p>}
                                    </CardContent>
                                )}
                            </Card>
                        </div>
                    </TabsContent>

                    {/* Donors */}
                    <TabsContent value="donors">
                        <Card>
                            <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-2">
                                <Input className="max-w-xs" placeholder={t('Search donors')} value={donorSearch} onChange={(e) => setDonorSearch(e.target.value)} />
                                <a href={`${base}/export?type=donors`}>
                                    <Button variant="outline">
                                        <Download className="me-2 h-4 w-4" />
                                        {t('Export CSV')}
                                    </Button>
                                </a>
                            </CardHeader>
                            <CardContent className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b text-muted-foreground">
                                            <th className="px-2 py-2 text-start font-medium">{t('Name')}</th>
                                            <th className="px-2 py-2 text-start font-medium">{t('Level')}</th>
                                            <th className="px-2 py-2 text-end font-medium">{t('Pledged')}</th>
                                            <th className="px-2 py-2 text-end font-medium">{t('Paid')}</th>
                                            <th className="px-2 py-2 text-end font-medium">{t('Balance')}</th>
                                            <th className="px-2 py-2 text-start font-medium">{t('Last gift')}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {filteredDonors.length === 0 && (
                                            <tr>
                                                <td colSpan={6} className="py-8 text-center text-muted-foreground">
                                                    {t('No donors yet.')}
                                                </td>
                                            </tr>
                                        )}
                                        {filteredDonors.map((d) => (
                                            <tr key={d.key} className="border-b last:border-0 hover:bg-muted/40">
                                                <td className="px-2 py-2">
                                                    <div className="font-medium">
                                                        {d.member_id ? <Link className="hover:underline" href={`/admin/members/${d.member_id}`}>{d.name}</Link> : d.name}
                                                        {d.is_anonymous && <span className="ms-2 text-xs text-muted-foreground">({t('anonymous')})</span>}
                                                    </div>
                                                    <div className="text-xs text-muted-foreground">
                                                        {d.member_id ? t('Member') : t('Non-member')}
                                                        {d.email ? ` · ${d.email}` : ''}
                                                        {d.dedications.length > 0 ? ` · ${d.dedications.join('; ')}` : ''}
                                                    </div>
                                                </td>
                                                <td className="px-2 py-2">{d.level ?? '—'}</td>
                                                <td className="px-2 py-2 text-end">{money(d.pledged)}</td>
                                                <td className="px-2 py-2 text-end">{money(d.paid)}</td>
                                                <td className={`px-2 py-2 text-end ${d.balance > 0 ? 'font-medium text-amber-700 dark:text-amber-400' : ''}`}>{money(d.balance)}</td>
                                                <td className="px-2 py-2">{d.last_gift_on ?? '—'}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </CardContent>
                        </Card>
                    </TabsContent>

                    {/* Pledges */}
                    <TabsContent value="pledges">
                        <Card>
                            <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-2">
                                <CardDescription>{t('Select pledges to remind, or leave none selected to remind everyone past due (:count).', { count: overdueCount })}</CardDescription>
                                <div className="flex flex-wrap gap-2">
                                    <Button variant="outline" onClick={() => post(`${base}/reminders`, { pledge_ids: selectedPledges }, t('Email pledge reminders now?'))}>
                                        <Mail className="me-2 h-4 w-4" />
                                        {t('Email reminders')}
                                    </Button>
                                    <Button variant="outline" onClick={() => openPrint(`${base}/reminders/print`, { pledge_ids: selectedPledges })}>
                                        <Printer className="me-2 h-4 w-4" />
                                        {t('Print reminders')}
                                    </Button>
                                    <a href={`${base}/export?type=pledges`}>
                                        <Button variant="outline">
                                            <Download className="me-2 h-4 w-4" />
                                            {t('Export CSV')}
                                        </Button>
                                    </a>
                                </div>
                            </CardHeader>
                            <CardContent className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b text-muted-foreground">
                                            <th className="w-8 px-2 py-2" />
                                            <th className="px-2 py-2 text-start font-medium">{t('Name')}</th>
                                            <th className="px-2 py-2 text-end font-medium">{t('Pledged')}</th>
                                            <th className="px-2 py-2 text-end font-medium">{t('Paid')}</th>
                                            <th className="px-2 py-2 text-end font-medium">{t('Balance')}</th>
                                            <th className="px-2 py-2 text-start font-medium">{t('Schedule')}</th>
                                            <th className="px-2 py-2 text-start font-medium">{t('Status')}</th>
                                            <th className="px-2 py-2 text-end font-medium">{t('Actions')}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {pledges.length === 0 && (
                                            <tr>
                                                <td colSpan={8} className="py-8 text-center text-muted-foreground">
                                                    {t('No pledges yet.')}
                                                </td>
                                            </tr>
                                        )}
                                        {pledges.map((p) => (
                                            <tr key={p.id} className="border-b last:border-0 hover:bg-muted/40">
                                                <td className="px-2 py-2">
                                                    {p.status === 'active' && (
                                                        <Checkbox checked={selectedPledges.includes(p.id)} onCheckedChange={() => toggle(selectedPledges, setSelectedPledges, p.id)} aria-label={t('Select pledge')} />
                                                    )}
                                                </td>
                                                <td className="px-2 py-2">
                                                    <div className="font-medium">{p.giver}</div>
                                                    <div className="text-xs text-muted-foreground">
                                                        {t('Pledged :date', { date: p.pledged_on })}
                                                        {p.dedication ? ` · ${p.dedication}` : ''}
                                                    </div>
                                                </td>
                                                <td className="px-2 py-2 text-end">{money(p.amount)}</td>
                                                <td className="px-2 py-2 text-end">{money(p.paid)}</td>
                                                <td className="px-2 py-2 text-end">{money(p.balance)}</td>
                                                <td className="px-2 py-2">
                                                    {t(SCHEDULE_LABELS[p.schedule] ?? p.schedule)}
                                                    {p.schedule !== 'one_time' ? ` × ${p.installments}` : ''}
                                                </td>
                                                <td className="px-2 py-2">
                                                    <StatusBadge status={p.status} />
                                                </td>
                                                <td className="px-2 py-2">
                                                    <div className="flex justify-end gap-2">
                                                        {p.status === 'active' && p.balance > 0 && (
                                                            <Button size="sm" variant="outline" onClick={() => setPayingPledge(p)}>
                                                                {t('Record payment')}
                                                            </Button>
                                                        )}
                                                        {p.status === 'active' && (
                                                            <Button size="sm" variant="ghost" onClick={() => post(`/admin/fundraising/pledges/${p.id}/cancel`, {}, t('Cancel this pledge? Unpaid invoices for it will be cancelled.'))}>
                                                                {t('Cancel')}
                                                            </Button>
                                                        )}
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </CardContent>
                        </Card>
                    </TabsContent>

                    {/* Gifts */}
                    <TabsContent value="gifts">
                        <Card>
                            <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-2">
                                <CardDescription>
                                    {t(summary.unthanked_gifts === 1 ? ':count gift not yet thanked.' : ':count gifts not yet thanked.', { count: summary.unthanked_gifts })} {t('Select gifts, or leave none selected to thank everyone not yet thanked.')}
                                </CardDescription>
                                <div className="flex flex-wrap gap-2">
                                    <Button variant="outline" onClick={() => post(`${base}/thank-yous`, { gift_ids: selectedGifts }, t('Email thank-you letters now?'))}>
                                        <Mail className="me-2 h-4 w-4" />
                                        {t('Email thank-yous')}
                                    </Button>
                                    <Button variant="outline" onClick={() => openPrint(`${base}/thank-yous/print`, { gift_ids: selectedGifts, mark_thanked: 1 })}>
                                        <Printer className="me-2 h-4 w-4" />
                                        {t('Print thank-yous')}
                                    </Button>
                                    <a href={`${base}/export?type=gifts`}>
                                        <Button variant="outline">
                                            <Download className="me-2 h-4 w-4" />
                                            {t('Export CSV')}
                                        </Button>
                                    </a>
                                </div>
                            </CardHeader>
                            <CardContent className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b text-muted-foreground">
                                            <th className="w-8 px-2 py-2" />
                                            <th className="px-2 py-2 text-start font-medium">{t('Date')}</th>
                                            <th className="px-2 py-2 text-start font-medium">{t('From')}</th>
                                            <th className="px-2 py-2 text-end font-medium">{t('Amount')}</th>
                                            <th className="px-2 py-2 text-start font-medium">{t('Method')}</th>
                                            <th className="px-2 py-2 text-start font-medium">{t('Thanked')}</th>
                                            <th className="px-2 py-2 text-end font-medium">{t('Actions')}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {gifts.length === 0 && (
                                            <tr>
                                                <td colSpan={7} className="py-8 text-center text-muted-foreground">
                                                    {t('No gifts yet.')}
                                                </td>
                                            </tr>
                                        )}
                                        {gifts.map((g) => (
                                            <tr key={g.id} className="border-b last:border-0 hover:bg-muted/40">
                                                <td className="px-2 py-2">
                                                    <Checkbox checked={selectedGifts.includes(g.id)} onCheckedChange={() => toggle(selectedGifts, setSelectedGifts, g.id)} aria-label={t('Select gift')} />
                                                </td>
                                                <td className="px-2 py-2">{g.received_on}</td>
                                                <td className="px-2 py-2">
                                                    <div className="font-medium">{g.giver}</div>
                                                    <div className="text-xs text-muted-foreground">
                                                        {g.pledge_id ? t('Toward pledge') : t('Outright gift')}
                                                        {g.dedication ? ` · ${g.dedication}` : ''}
                                                    </div>
                                                </td>
                                                <td className="px-2 py-2 text-end">{money(g.amount)}</td>
                                                <td className="px-2 py-2">
                                                    {t(METHOD_LABELS[g.method] ?? g.method)}
                                                    {g.reference ? <span className="text-xs text-muted-foreground"> #{g.reference}</span> : null}
                                                </td>
                                                <td className="px-2 py-2">{g.thanked_at ? g.thanked_at.slice(0, 10) : <span className="text-amber-700 dark:text-amber-400">{t('Not yet')}</span>}</td>
                                                <td className="px-2 py-2">
                                                    <div className="flex justify-end gap-1">
                                                        <Button size="sm" variant="ghost" onClick={() => setEditingGift(g)} aria-label={t('Edit gift')}>
                                                            <Edit className="h-4 w-4" />
                                                        </Button>
                                                        {!g.from_invoice && (
                                                            <Button
                                                                size="sm"
                                                                variant="ghost"
                                                                aria-label={t('Delete gift')}
                                                                onClick={() => {
                                                                    if (window.confirm(t('Delete this gift?'))) router.delete(`/admin/fundraising/gifts/${g.id}`, { preserveScroll: true });
                                                                }}
                                                            >
                                                                <Trash2 className="h-4 w-4" />
                                                            </Button>
                                                        )}
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </CardContent>
                        </Card>
                    </TabsContent>

                    {/* Outreach */}
                    <TabsContent value="outreach" className="space-y-4">
                        <AppealComposer campaignId={campaign.id} hasComparison={Boolean(campaign.compare_campaign)} />

                        {appeals.length > 0 && (
                            <Card>
                                <CardHeader>
                                    <CardTitle>{t('Appeals sent')}</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <ul className="divide-y text-sm">
                                        {appeals.map((a) => (
                                            <li key={a.id} className="flex flex-wrap justify-between gap-2 py-2">
                                                <span className="font-medium">{a.subject}</span>
                                                <span className="text-muted-foreground">
                                                    {t(AUDIENCES[a.audience] ?? a.audience)} · {t(':count sent', { count: a.sent_count })} · {a.sent_at?.slice(0, 10)}
                                                    {a.sender ? ` · ${a.sender.name}` : ''}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                </CardContent>
                            </Card>
                        )}

                        <div className="grid gap-4 lg:grid-cols-2">
                            <Card>
                                <CardHeader className="flex flex-row items-start justify-between gap-2">
                                    <div>
                                        <CardTitle>{t('Not yet asked or given')}</CardTitle>
                                        <CardDescription>{t(notYetGiven.length === 1 ? ':count current member has no pledge or gift here yet.' : ':count current members have no pledge or gift here yet.', { count: notYetGiven.length })}</CardDescription>
                                    </div>
                                    <a href={`${base}/export?type=not_given`}>
                                        <Button variant="outline" size="sm">
                                            <Download className="h-4 w-4" />
                                        </Button>
                                    </a>
                                </CardHeader>
                                <CardContent className="max-h-80 overflow-y-auto">
                                    <ul className="divide-y text-sm">
                                        {notYetGiven.slice(0, 200).map((m) => (
                                            <li key={m.id} className="flex justify-between gap-2 py-1.5">
                                                <Link className="hover:underline" href={`/admin/members/${m.id}`}>
                                                    {m.first_name} {m.last_name}
                                                </Link>
                                                <span className="text-muted-foreground">{m.email ?? m.phone1 ?? t('No contact info')}</span>
                                            </li>
                                        ))}
                                    </ul>
                                </CardContent>
                            </Card>
                            <Card>
                                <CardHeader className="flex flex-row items-start justify-between gap-2">
                                    <div>
                                        <CardTitle>{t('Lapsed donors')}</CardTitle>
                                        <CardDescription>
                                            {campaign.compare_campaign
                                                ? t('Gave to :name but not yet to this campaign.', { name: campaign.compare_campaign })
                                                : t('Choose a comparison campaign in Edit to see who gave last time but not this time.')}
                                        </CardDescription>
                                    </div>
                                    {campaign.compare_campaign && (
                                        <a href={`${base}/export?type=lapsed`}>
                                            <Button variant="outline" size="sm">
                                                <Download className="h-4 w-4" />
                                            </Button>
                                        </a>
                                    )}
                                </CardHeader>
                                <CardContent className="max-h-80 overflow-y-auto">
                                    <ul className="divide-y text-sm">
                                        {lapsed.map((d) => (
                                            <li key={d.key} className="flex justify-between gap-2 py-1.5">
                                                <span>{d.name}</span>
                                                <span className="text-muted-foreground">{t('Last time :amount', { amount: money(d.committed) })}</span>
                                            </li>
                                        ))}
                                    </ul>
                                </CardContent>
                            </Card>
                        </div>
                    </TabsContent>

                    {/* Reports */}
                    <TabsContent value="reports" className="space-y-4">
                        {comparison && (
                            <Card>
                                <CardHeader>
                                    <CardTitle>{t('Compared with :name', { name: comparison.previous.name })}</CardTitle>
                                    <CardDescription>
                                        {t(':retained donors gave again (:rate%); :new are new.', {
                                            retained: comparison.retained_donors,
                                            rate: comparison.retention_rate ?? 0,
                                            new: comparison.new_donors,
                                        })}
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="border-b text-muted-foreground">
                                                <th className="py-2 text-start font-medium" />
                                                <th className="py-2 text-end font-medium">{t('This campaign')}</th>
                                                <th className="py-2 text-end font-medium">{comparison.previous.name}</th>
                                                <th className="py-2 text-end font-medium">{t('Change')}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {comparison.rows.map((r) => {
                                                const fmt = (v: number | null) =>
                                                    v === null ? '—' : r.metric === 'donor_count' ? String(v) : r.metric === 'participation_rate' ? `${v}%` : money(v);
                                                return (
                                                    <tr key={r.metric} className="border-b last:border-0">
                                                        <td className="py-2">{t(METRIC_LABELS[r.metric] ?? r.metric)}</td>
                                                        <td className="py-2 text-end font-medium">{fmt(r.current)}</td>
                                                        <td className="py-2 text-end">{fmt(r.previous)}</td>
                                                        <td className={`py-2 text-end ${r.change !== null && r.change < 0 ? 'text-red-600' : 'text-green-700'}`}>
                                                            {r.change === null ? '—' : `${r.change > 0 ? '+' : ''}${r.change}%`}
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </CardContent>
                            </Card>
                        )}

                        <Card>
                            <CardHeader className="flex flex-row items-start justify-between gap-2">
                                <div>
                                    <CardTitle>{t('Pledge aging')}</CardTitle>
                                    <CardDescription>{t('Unpaid pledge money by how late each installment is.')}</CardDescription>
                                </div>
                                <a href={`${base}/export?type=aging`}>
                                    <Button variant="outline">
                                        <Download className="me-2 h-4 w-4" />
                                        {t('Export CSV')}
                                    </Button>
                                </a>
                            </CardHeader>
                            <CardContent className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b text-muted-foreground">
                                            <th className="px-2 py-2 text-start font-medium">{t('Name')}</th>
                                            {Object.entries(AGING_LABELS).map(([k, v]) => (
                                                <th key={k} className="px-2 py-2 text-end font-medium">
                                                    {t(v)}
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {aging.rows.length === 0 && (
                                            <tr>
                                                <td colSpan={6} className="py-6 text-center text-muted-foreground">
                                                    {t('Nothing owed.')}
                                                </td>
                                            </tr>
                                        )}
                                        {aging.rows.map((r) => (
                                            <tr key={r.pledge_id} className="border-b last:border-0">
                                                <td className="px-2 py-2">{r.name}</td>
                                                {Object.keys(AGING_LABELS).map((k) => (
                                                    <td key={k} className={`px-2 py-2 text-end ${k !== 'current' && r.buckets[k] > 0 ? 'text-red-600' : ''}`}>
                                                        {r.buckets[k] > 0 ? money(r.buckets[k]) : '—'}
                                                    </td>
                                                ))}
                                            </tr>
                                        ))}
                                    </tbody>
                                    {aging.rows.length > 0 && (
                                        <tfoot>
                                            <tr className="border-t-2 font-semibold">
                                                <td className="px-2 py-2">{t('Total')}</td>
                                                {Object.keys(AGING_LABELS).map((k) => (
                                                    <td key={k} className="px-2 py-2 text-end">
                                                        {money(aging.totals[k])}
                                                    </td>
                                                ))}
                                            </tr>
                                        </tfoot>
                                    )}
                                </table>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>{t('Received by method')}</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <table className="w-full text-sm">
                                    <tbody>
                                        {summary.by_method.length === 0 && (
                                            <tr>
                                                <td className="py-4 text-center text-muted-foreground">{t('No gifts yet.')}</td>
                                            </tr>
                                        )}
                                        {summary.by_method.map((m) => (
                                            <tr key={m.method} className="border-b last:border-0">
                                                <td className="py-2">{t(METHOD_LABELS[m.method] ?? m.method)}</td>
                                                <td className="py-2 text-end text-muted-foreground">{t(m.count === 1 ? ':count gift' : ':count gifts', { count: m.count })}</td>
                                                <td className="py-2 text-end font-medium">{money(m.amount)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </CardContent>
                        </Card>
                    </TabsContent>
                </Tabs>
            </div>

            <PledgeDialog campaignId={campaign.id} open={pledgeOpen} onOpenChange={setPledgeOpen} />
            <GiftDialog campaignId={campaign.id} open={giftOpen} onOpenChange={setGiftOpen} />
            <PledgePaymentDialog pledge={payingPledge} onClose={() => setPayingPledge(null)} />
            <EditGiftDialog gift={editingGift} onClose={() => setEditingGift(null)} />
        </AppLayout>
    );
}

function AppealComposer({ campaignId, hasComparison }: { campaignId: number; hasComparison: boolean }) {
    const { t } = useTranslation();
    const [audience, setAudience] = useState('not_given');
    const [subject, setSubject] = useState('');
    const [body, setBody] = useState('');
    const [preview, setPreview] = useState<{ count: number; unsubscribed: number; html: string; sample: string } | null>(null);
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);

    const csrf = () => (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';

    const loadPreview = async () => {
        setError('');
        setBusy(true);
        try {
            const res = await fetch(`/admin/fundraising/${campaignId}/appeals/preview`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ audience, subject, body }),
            });
            const json = await res.json();
            if (!res.ok) {
                setError(Object.values((json.errors ?? {}) as Record<string, string[]>)[0]?.[0] ?? t('Something went wrong.'));
                setPreview(null);
            } else {
                setPreview(json);
            }
        } finally {
            setBusy(false);
        }
    };

    const send = () => {
        if (!preview) return;
        if (!window.confirm(t(preview.count === 1 ? 'Send this appeal to :count person now?' : 'Send this appeal to :count people now?', { count: preview.count }))) return;
        router.post(`/admin/fundraising/${campaignId}/appeals`, { audience, subject, body }, { preserveScroll: true, onSuccess: () => setPreview(null) });
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('Send an appeal')}</CardTitle>
                <CardDescription>
                    {t('Write once; each person gets a personal copy with a Give button when the public page is on. You can use')}{' '}
                    <code className="text-xs">{'{{first_name}} {{full_name}} {{campaign_name}} {{give_url}} {{pledge_balance}}'}</code>
                </CardDescription>
            </CardHeader>
            <CardContent className="space-y-3">
                <div className="space-y-1">
                    <Label>{t('Send to')}</Label>
                    <Select
                        value={audience}
                        onValueChange={(v) => {
                            setAudience(v);
                            setPreview(null);
                        }}
                    >
                        <SelectTrigger>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {Object.entries(AUDIENCES)
                                .filter(([k]) => k !== 'lapsed' || hasComparison)
                                .map(([k, v]) => (
                                    <SelectItem key={k} value={k}>
                                        {t(v)}
                                    </SelectItem>
                                ))}
                        </SelectContent>
                    </Select>
                </div>
                <div className="space-y-1">
                    <Label htmlFor="appeal-subject">{t('Subject')}</Label>
                    <Input id="appeal-subject" value={subject} onChange={(e) => { setSubject(e.target.value); setPreview(null); }} />
                </div>
                <div className="space-y-1">
                    <Label htmlFor="appeal-body">{t('Message')}</Label>
                    <Textarea
                        id="appeal-body"
                        rows={8}
                        value={body}
                        placeholder={t('Dear {{first_name}}, ...')}
                        onChange={(e) => {
                            setBody(e.target.value);
                            setPreview(null);
                        }}
                    />
                </div>
                {error && <p className="text-sm text-red-600">{error}</p>}
                <div className="flex flex-wrap gap-2">
                    <Button variant="outline" onClick={loadPreview} disabled={busy}>
                        {t('Preview')}
                    </Button>
                    <Button onClick={send} disabled={!preview || preview.count === 0}>
                        <Mail className="me-2 h-4 w-4" />
                        {preview ? t(preview.count === 1 ? 'Send to :count person' : 'Send to :count people', { count: preview.count }) : t('Preview first')}
                    </Button>
                </div>
                {preview && (
                    <div className="rounded-md border">
                        <div className="border-b bg-muted/50 px-3 py-2 text-xs text-muted-foreground">
                            {t(preview.count === 1 ? 'Preview as :name · :count recipient' : 'Preview as :name · :count recipients', { name: preview.sample, count: preview.count })}
                            {preview.unsubscribed > 0 &&
                                ` · ${t(':count unsubscribed and left out', { count: preview.unsubscribed })}`}
                        </div>
                        <div className="bg-white p-4 text-black" dangerouslySetInnerHTML={{ __html: preview.html }} />
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
