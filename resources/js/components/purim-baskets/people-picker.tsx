import { type Person } from '@/components/purim-baskets/types';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { useTranslation } from '@/hooks/use-translation';
import { useMemo, useState } from 'react';

interface Props {
    people: Person[];
    value: number[];
    onChange: (ids: number[]) => void;
    /** Names the search box and list for screen readers. */
    label: string;
}

/** A list of people to tick, narrowed by typing part of a name. */
export default function PeoplePicker({ people, value, onChange, label }: Readonly<Props>) {
    const { t } = useTranslation();
    const [search, setSearch] = useState('');
    const chosen = useMemo(() => new Set(value), [value]);

    const words = search.toLocaleLowerCase().split(/\s+/).filter(Boolean);
    const shown = people.filter((person) => words.every((word) => person.name.toLocaleLowerCase().includes(word)));

    const toggle = (id: number, on: boolean) => onChange(on ? [...value, id] : value.filter((other) => other !== id));

    return (
        <div className="space-y-2">
            <Input type="search" value={search} onChange={(e) => setSearch(e.target.value)} placeholder={t('Search by name')} aria-label={`${label}: ${t('Search by name')}`} />
            <div role="group" aria-label={label} className="relative max-h-80 overflow-y-auto rounded-md border p-2">
                {shown.length === 0 && <p className="p-2 text-sm text-muted-foreground">{t('No one found.')}</p>}
                <div className="grid sm:grid-cols-2">
                    {shown.map((person) => (
                        <label key={person.id} className="flex cursor-pointer items-center gap-2 rounded px-2 py-1.5 text-sm hover:bg-muted">
                            <Checkbox checked={chosen.has(person.id)} onCheckedChange={(on) => toggle(person.id, on === true)} />
                            <bdi>{person.name}</bdi>
                        </label>
                    ))}
                </div>
            </div>
            <p className="text-sm text-muted-foreground" aria-live="polite">{t('Chosen: :count', { count: value.length })}</p>
        </div>
    );
}
