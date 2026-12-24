import { Card, CardContent } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import { Fragment } from 'react';

/** Details a member hides arrive blank from the server. */
export interface DirectoryEntry {
    id: number;
    first_name: string | null;
    last_name: string | null;
    household: string[];
    phone1: string | null;
    phone2: string | null;
    email: string | null;
    address: string[];
}

export default function EntryCard({ entry }: Readonly<{ entry: DirectoryEntry }>) {
    const { t } = useTranslation();
    const phones = [entry.phone1, entry.phone2].filter((phone) => phone !== null);

    return (
        <Card className="py-4">
            <CardContent className="space-y-1 px-4 text-sm break-words">
                <h2 className="text-base font-semibold">
                    <bdi>
                        {entry.first_name} {entry.last_name}
                    </bdi>
                </h2>
                {entry.household.length > 0 && (
                    <p className="text-muted-foreground">
                        {t('Household')}:{' '}
                        {/* Each name on its own, or a Hebrew one reorders the names beside it. */}
                        {entry.household.map((name, i) => (
                            <Fragment key={i}>
                                {i > 0 && ', '}
                                <bdi>{name}</bdi>
                            </Fragment>
                        ))}
                    </p>
                )}
                {phones.map((phone, i) => (
                    <p key={i}>
                        <a href={`tel:${phone}`} className="hover:underline">
                            <bdi>{phone}</bdi>
                        </a>
                    </p>
                ))}
                {entry.email && (
                    <p>
                        <a href={`mailto:${entry.email}`} className="hover:underline">
                            <bdi>{entry.email}</bdi>
                        </a>
                    </p>
                )}
                {entry.address.map((line, i) => (
                    <p key={i}>
                        <bdi>{line}</bdi>
                    </p>
                ))}
            </CardContent>
        </Card>
    );
}
