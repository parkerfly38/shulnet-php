import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import { useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';
import ChoiceFields, { type DirectoryChoices } from './choice-fields';

export interface DirectoryEntryChoices {
    choices: DirectoryChoices;
    /** False while the office's defaults still apply. */
    chosen: boolean;
}

interface Props {
    directory: DirectoryEntryChoices;
    url: string;
    /** Worded for the office, choosing on a member's behalf. */
    office?: boolean;
}

export default function MemberChoicesForm({ directory, url, office = false }: Readonly<Props>) {
    const { t } = useTranslation();
    const { data, setData, put, processing, recentlySuccessful } = useForm<DirectoryChoices>(directory.choices);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        put(url, { preserveScroll: true });
    };

    const description = office ? t('What other members can see about this member.') : t('Choose what other members can see about you.');
    const undecided = office
        ? t('This member has not chosen yet, so the default settings apply.')
        : t("You haven't chosen yet, so the office's default settings apply. Save to keep your own.");

    return (
        <form onSubmit={submit}>
            <Card>
                <CardHeader>
                    <CardTitle>{t('Member Directory')}</CardTitle>
                    <CardDescription>{description}</CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    <ChoiceFields choices={data} onChange={setData} />
                    {!directory.chosen && <p className="text-sm text-muted-foreground">{undecided}</p>}
                    <div className="flex items-center gap-3">
                        <Button type="submit" disabled={processing}>
                            {t('Save directory choices')}
                        </Button>
                        {/* The page's own message is at the top, out of sight from here. */}
                        <span role="status" className="text-sm text-muted-foreground">
                            {recentlySuccessful && t('Saved')}
                        </span>
                    </div>
                </CardContent>
            </Card>
        </form>
    );
}
