import EntryCard, { type DirectoryEntry } from '@/components/member-directory/entry-card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { Head, Link, router } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';

interface Props {
    entries: {
        data: DirectoryEntry[];
        total: number;
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    search: string;
    canChoose: boolean;
}

export default function Directory({ entries, search, canChoose }: Readonly<Props>) {
    const { t } = useTranslation();
    const [name, setName] = useState(search);

    const find = (value: string) => router.get('/member/directory', value.trim() ? { search: value.trim() } : {}, { preserveState: true });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        find(name);
    };

    return (
        <AppLayout>
            <Head title={t('Member Directory')} />
            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold">{t('Member Directory')}</h1>
                        <p className="text-muted-foreground">{t('For members only. Each member chooses what to show here.')}</p>
                    </div>
                    {canChoose && (
                        <Button variant="outline" asChild>
                            <Link href="/member/profile#directory">{t('Choose what I show')}</Link>
                        </Button>
                    )}
                </div>

                <form onSubmit={submit} className="flex max-w-xl gap-2" role="search">
                    <Input type="search" value={name} maxLength={100} onChange={(e) => setName(e.target.value)} placeholder={t('Search by name...')} aria-label={t('Search by name...')} />
                    <Button type="submit">{t('Search')}</Button>
                    {search && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => {
                                setName('');
                                find('');
                            }}
                        >
                            {t('Clear')}
                        </Button>
                    )}
                </form>

                {entries.data.length === 0 && <p className="text-muted-foreground">{search ? t('Nobody by that name is listed.') : t('Nobody is listed.')}</p>}
                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    {entries.data.map((entry) => (
                        <EntryCard key={entry.id} entry={entry} />
                    ))}
                </div>

                {entries.last_page > 1 && (
                    <div className="flex items-center gap-3 text-sm">
                        {entries.prev_page_url && (
                            <Button variant="outline" asChild>
                                <Link href={entries.prev_page_url}>{t('Previous')}</Link>
                            </Button>
                        )}
                        <span>{t('Page :current of :last', { current: entries.current_page, last: entries.last_page })}</span>
                        {entries.next_page_url && (
                            <Button variant="outline" asChild>
                                <Link href={entries.next_page_url}>{t('Next')}</Link>
                            </Button>
                        )}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
