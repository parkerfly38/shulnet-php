import AsyncMemberSelect from '@/components/async-member-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import { usePage } from '@inertiajs/react';
import { X } from 'lucide-react';
import { type FormEvent, useState } from 'react';

export interface HistoryFilters {
    view: 'received' | 'waiting';
    from: string;
    to: string;
    months: number;
    honor: string | null;
    member_id: number | null;
}

interface Props {
    filters: HistoryFilters;
    member: { id: number; first_name: string; last_name: string } | null;
    types: { key: string; name: string }[];
    onApply: (filters: HistoryFilters) => void;
}

const ALL = 'all';

export default function HistoryFiltersForm({ filters, member, types, onApply }: Readonly<Props>) {
    const { t } = useTranslation();
    const { errors } = usePage().props;
    const [draft, setDraft] = useState({ from: filters.from, to: filters.to, months: String(filters.months), honor: filters.honor ?? ALL });

    // A chosen member applies at once, so the page can show their name.
    const apply = (memberId: number | null) =>
        onApply({ ...filters, from: draft.from, to: draft.to, months: Number(draft.months), honor: draft.honor === ALL ? null : draft.honor, member_id: memberId });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        apply(filters.member_id);
    };

    const memberName = member ? `${member.first_name} ${member.last_name}` : '';
    const input = (id: 'from' | 'to' | 'months', label: string, props: React.ComponentProps<'input'>) => (
        <div className="space-y-1">
            <Label htmlFor={id}>{label}</Label>
            <Input id={id} required value={draft[id]} onChange={(e) => setDraft({ ...draft, [id]: e.target.value })} {...props} />
            {errors[id] && <p className="text-sm text-destructive">{errors[id]}</p>}
        </div>
    );

    return (
        <form onSubmit={submit} className="flex flex-wrap items-end gap-4">
            {filters.view === 'received' ? (
                <>
                    {input('from', t('From'), { type: 'date' })}
                    {input('to', t('To'), { type: 'date' })}
                </>
            ) : (
                input('months', t('Months without an honor'), { type: 'number', min: 1, max: 120 })
            )}
            <div className="space-y-1">
                <Label htmlFor="honor">{t('Kind of honor')}</Label>
                <Select value={draft.honor} onValueChange={(honor) => setDraft({ ...draft, honor })}>
                    <SelectTrigger id="honor" className="w-64">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value={ALL}>{t('All honors')}</SelectItem>
                        <SelectItem value="aliyot">{t('All aliyot (including Maftir)')}</SelectItem>
                        {types.map((type) => (
                            <SelectItem key={type.key} value={type.key}>
                                {type.name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>
            <div className="w-56 space-y-1">
                <span className="text-sm leading-none font-medium">{t('Member')}</span>
                {member ? (
                    <Button type="button" variant="outline" className="w-full justify-between" aria-label={t('Remove :name from the filter', { name: memberName })} onClick={() => apply(null)}>
                        <bdi className="truncate">{memberName}</bdi>
                        <X className="h-4 w-4" aria-hidden />
                    </Button>
                ) : (
                    <AsyncMemberSelect onChange={apply} placeholder={t('Any member')} />
                )}
            </div>
            <Button type="submit">{t('Show')}</Button>
        </form>
    );
}
