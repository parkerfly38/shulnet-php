import { FormEvent, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { useTranslation } from '@/hooks/use-translation';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Card, CardContent, CardDescription, CardHeader } from '@/components/ui/card';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import FlashMessages from '@/components/seating/flash-messages';
import { useMoney } from '@/components/fundraising/shared';
import { Edit } from 'lucide-react';
import { type BreadcrumbItem } from '@/types';

interface Donor {
    id: number;
    first_name: string;
    last_name: string;
    email: string | null;
    phone: string | null;
    address_line_1: string | null;
    address_line_2: string | null;
    city: string | null;
    state: string | null;
    zip: string | null;
    country: string | null;
    notes: string | null;
    gifts_count: number;
    gifts_sum_amount: string | null;
}

const FIELDS: [keyof Donor, string][] = [
    ['first_name', 'First name'],
    ['last_name', 'Last name'],
    ['email', 'Email'],
    ['phone', 'Phone'],
    ['address_line_1', 'Address line 1'],
    ['address_line_2', 'Address line 2'],
    ['city', 'City'],
    ['state', 'State'],
    ['zip', 'ZIP'],
    ['country', 'Country'],
];

export default function Donors({ donors }: { donors: Donor[] }) {
    const { t } = useTranslation();
    const money = useMoney();
    const [search, setSearch] = useState('');
    const [editing, setEditing] = useState<Donor | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Fundraising', href: '/admin/fundraising' },
        { title: 'Non-member Donors', href: '/admin/fundraising/donors' },
    ];

    const q = search.trim().toLowerCase();
    const rows = q ? donors.filter((d) => `${d.first_name} ${d.last_name} ${d.email ?? ''}`.toLowerCase().includes(q)) : donors;

    const save = (e: FormEvent) => {
        e.preventDefault();
        if (!editing) return;
        router.put(`/admin/fundraising/donors/${editing.id}`, editing as never, {
            preserveScroll: true,
            onError: (err) => setErrors(err as Record<string, string>),
            onSuccess: () => {
                setEditing(null);
                setErrors({});
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Non-member Donors')} />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">{t('Non-member Donors')}</h1>
                    <p className="mt-1 text-muted-foreground">{t('People who give but are not members. They are added when someone gives online or staff record their gift.')}</p>
                </div>
                <FlashMessages />
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between gap-2">
                        <Input className="max-w-xs" placeholder={t('Search donors')} value={search} onChange={(e) => setSearch(e.target.value)} />
                        <CardDescription>{t(donors.length === 1 ? ':count donor' : ':count donors', { count: donors.length })}</CardDescription>
                    </CardHeader>
                    <CardContent className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b text-muted-foreground">
                                    <th className="px-2 py-2 text-start font-medium">{t('Name')}</th>
                                    <th className="px-2 py-2 text-start font-medium">{t('Contact')}</th>
                                    <th className="px-2 py-2 text-end font-medium">{t('Gifts')}</th>
                                    <th className="px-2 py-2 text-end font-medium">{t('Total given')}</th>
                                    <th className="px-2 py-2" />
                                </tr>
                            </thead>
                            <tbody>
                                {rows.length === 0 && (
                                    <tr>
                                        <td colSpan={5} className="py-8 text-center text-muted-foreground">
                                            {t('No non-member donors yet.')}
                                        </td>
                                    </tr>
                                )}
                                {rows.map((d) => (
                                    <tr key={d.id} className="border-b last:border-0">
                                        <td className="px-2 py-2 font-medium">
                                            {d.first_name} {d.last_name}
                                        </td>
                                        <td className="px-2 py-2 text-muted-foreground">{[d.email, d.phone, d.city].filter(Boolean).join(' · ')}</td>
                                        <td className="px-2 py-2 text-end">{d.gifts_count}</td>
                                        <td className="px-2 py-2 text-end">{money(d.gifts_sum_amount ?? 0)}</td>
                                        <td className="px-2 py-2 text-end">
                                            <Button size="sm" variant="ghost" onClick={() => setEditing(d)} aria-label={t('Edit donor')}>
                                                <Edit className="h-4 w-4" />
                                            </Button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </CardContent>
                </Card>
            </div>

            {editing && (
                <Dialog open onOpenChange={(o) => !o && setEditing(null)}>
                    <DialogContent className="sm:max-w-xl">
                        <form onSubmit={save} className="space-y-4">
                            <DialogHeader>
                                <DialogTitle>{t('Edit donor')}</DialogTitle>
                            </DialogHeader>
                            <div className="grid gap-3 sm:grid-cols-2">
                                {FIELDS.map(([key, label]) => (
                                    <div key={key} className="space-y-1">
                                        <Label htmlFor={`donor-${key}`}>{t(label)}</Label>
                                        <Input id={`donor-${key}`} value={(editing[key] as string | null) ?? ''} onChange={(e) => setEditing({ ...editing, [key]: e.target.value })} />
                                        {errors[key] && <p className="text-sm text-red-600">{errors[key]}</p>}
                                    </div>
                                ))}
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="donor-notes">{t('Notes')}</Label>
                                <Textarea id="donor-notes" rows={2} value={editing.notes ?? ''} onChange={(e) => setEditing({ ...editing, notes: e.target.value })} />
                            </div>
                            <DialogFooter>
                                <Button type="button" variant="outline" onClick={() => setEditing(null)}>
                                    {t('Cancel')}
                                </Button>
                                <Button type="submit">{t('Save')}</Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            )}
        </AppLayout>
    );
}
