import FlashMessages from '@/components/seating/flash-messages';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { Upload } from 'lucide-react';
import { type FormEvent } from 'react';
import { selectClass, StatusBadge } from '@/components/data-migration/shared';

interface Option {
    key: string;
    label: string;
    description: string;
}

interface ImportRow {
    id: number;
    source: string;
    entity: string;
    original_filename: string;
    row_count: number;
    status: string;
    created_at: string | null;
    committed_at: string | null;
    user: string | null;
}

interface Props {
    imports: ImportRow[];
    sources: Option[];
    entities: Option[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Settings', href: '/admin/settings' },
    { title: 'Data Migration', href: '/admin/data-migration' },
];

export default function DataMigrationIndex({ imports, sources, entities }: Readonly<Props>) {
    const { t } = useTranslation();
    const { data, setData, post, processing, errors, progress } = useForm<{ source: string; entity: string; file: File | null }>({
        source: sources[0]?.key ?? '',
        entity: entities[0]?.key ?? '',
        file: null,
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        post('/admin/data-migration', { forceFormData: true });
    };

    const source = sources.find((s) => s.key === data.source);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Data Migration')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">{t('Data Migration')}</h1>
                    <p className="mt-1 text-muted-foreground">
                        {t('Bring people, financial history, yahrzeits, seats and honors over from another synagogue management system.')}
                    </p>
                </div>

                <FlashMessages />

                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Upload an export')}</CardTitle>
                            <CardDescription>
                                {t('Upload one CSV or Excel file per record type. You will map its columns and run a dry run before anything is saved.')}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={submit} className="space-y-4">
                                <div>
                                    <Label htmlFor="source">{t('Source format')}</Label>
                                    <select id="source" className={selectClass} value={data.source} onChange={(e) => setData('source', e.target.value)}>
                                        {sources.map((s) => (
                                            <option key={s.key} value={s.key}>{t(s.label)}</option>
                                        ))}
                                    </select>
                                    {source && <p className="mt-1 text-xs text-muted-foreground">{t(source.description)}</p>}
                                    {errors.source && <p className="mt-1 text-sm text-red-600">{errors.source}</p>}
                                </div>
                                <div>
                                    <Label htmlFor="entity">{t('Record type')}</Label>
                                    <select id="entity" className={selectClass} value={data.entity} onChange={(e) => setData('entity', e.target.value)}>
                                        {entities.map((entity) => (
                                            <option key={entity.key} value={entity.key}>{t(entity.label)}</option>
                                        ))}
                                    </select>
                                    {errors.entity && <p className="mt-1 text-sm text-red-600">{errors.entity}</p>}
                                </div>
                                <div>
                                    <Label htmlFor="file">{t('File')}</Label>
                                    <Input id="file" type="file" accept=".csv,.txt,.xlsx,.xls" onChange={(e) => setData('file', e.target.files?.[0] ?? null)} />
                                    {errors.file && <p className="mt-1 text-sm text-red-600">{errors.file}</p>}
                                    {progress && <p className="mt-1 text-xs text-muted-foreground">{progress.percentage}%</p>}
                                </div>
                                <Button type="submit" disabled={processing || !data.file}>
                                    <Upload className="me-2 h-4 w-4" />
                                    {t('Upload and map columns')}
                                </Button>
                            </form>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Import in this order')}</CardTitle>
                            <CardDescription>
                                {t('Records refer to each other by the IDs from your old system, so import people first. Re-importing a file never creates duplicates.')}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <ol className="list-decimal space-y-2 ps-5 text-sm">
                                {entities.map((entity) => (
                                    <li key={entity.key}>
                                        <span className="font-medium">{t(entity.label)}</span>
                                        <span className="text-muted-foreground"> — {t(entity.description)}</span>
                                    </li>
                                ))}
                            </ol>
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Uploads')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {imports.length === 0 ? (
                            <p className="text-sm text-muted-foreground">{t('Nothing uploaded yet.')}</p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="min-w-full text-sm">
                                    <thead>
                                        <tr className="border-b text-muted-foreground">
                                            <th className="py-2 pe-4 text-start font-medium">{t('File')}</th>
                                            <th className="py-2 pe-4 text-start font-medium">{t('Record type')}</th>
                                            <th className="py-2 pe-4 text-start font-medium">{t('Source format')}</th>
                                            <th className="py-2 pe-4 text-end font-medium">{t('Rows')}</th>
                                            <th className="py-2 pe-4 text-start font-medium">{t('Status')}</th>
                                            <th className="py-2 pe-4 text-start font-medium">{t('Uploaded')}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {imports.map((row) => (
                                            <tr key={row.id} className="border-b last:border-0">
                                                <td className="py-2 pe-4">
                                                    <Link href={`/admin/data-migration/${row.id}`} className="text-blue-600 hover:underline dark:text-blue-400">
                                                        {row.original_filename}
                                                    </Link>
                                                </td>
                                                <td className="py-2 pe-4">{t(row.entity)}</td>
                                                <td className="py-2 pe-4">{t(row.source)}</td>
                                                <td className="py-2 pe-4 text-end">{row.row_count}</td>
                                                <td className="py-2 pe-4"><StatusBadge status={row.status} /></td>
                                                <td className="py-2 pe-4 whitespace-nowrap">
                                                    {row.created_at ? new Date(row.created_at).toLocaleString() : ''}
                                                    {row.user && <Badge variant="outline" className="ms-2">{row.user}</Badge>}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
