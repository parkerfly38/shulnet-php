import FlashMessages from '@/components/seating/flash-messages';
import MySignUps, { type MySignUp } from '@/components/sign-ups/my-sign-ups';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { ClipboardList } from 'lucide-react';

interface Props {
    sheets: { id: number; name: string; description: string | null; open_count: number }[];
    mine: MySignUp[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'My Dashboard', href: '/member/dashboard' },
    { title: 'Sign-ups', href: '/member/sign-ups' },
];

export default function MemberSignUpsIndex({ sheets, mine }: Readonly<Props>) {
    const { t } = useTranslation();

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Sign-ups')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">{t('Sign-ups')}</h1>
                    <p className="mt-1 text-muted-foreground">{t('Bring a meal, sponsor a kiddush, or help with something else.')}</p>
                </div>

                <FlashMessages />
                <MySignUps signUps={mine} showSheet />

                {sheets.length === 0 ? (
                    <Card>
                        <CardContent className="flex flex-col items-center gap-3 py-12 text-center">
                            <ClipboardList className="h-10 w-10 text-muted-foreground" />
                            <p className="text-muted-foreground">{t('There is nothing to sign up for right now.')}</p>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2">
                        {sheets.map((sheet) => (
                            <Card key={sheet.id}>
                                <CardHeader>
                                    <CardTitle>{sheet.name}</CardTitle>
                                    {sheet.description && <CardDescription className="line-clamp-3 whitespace-pre-line">{sheet.description}</CardDescription>}
                                </CardHeader>
                                <CardContent className="mt-auto flex flex-wrap items-center justify-between gap-2">
                                    <span className="text-sm text-muted-foreground">
                                        {sheet.open_count > 0 ? t('Open slots: :count', { count: sheet.open_count }) : t('All slots are taken')}
                                    </span>
                                    <Button asChild variant={sheet.open_count > 0 ? 'default' : 'outline'}>
                                        <Link href={`/member/sign-ups/${sheet.id}`}>{sheet.open_count > 0 ? t('Choose a slot') : t('View')}</Link>
                                    </Button>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
