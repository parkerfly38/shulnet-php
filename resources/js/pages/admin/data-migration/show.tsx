import { selectClass, StatusBadge, SummaryPanel, type RunSummary } from '@/components/data-migration/shared';
import FlashMessages from '@/components/seating/flash-messages';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { Database, FlaskConical, Save, Trash2 } from 'lucide-react';
import { useMemo, useState } from 'react';

interface Field {
    field: string;
    label: string;
    required: boolean;
    help: string | null;
}

interface ValueMapEditor {
    field: string;
    label: string;
    column: string;
    options: { value: string; label: string }[];
    values: { raw: string; count: number; mapped: string | null }[];
    truncated: boolean;
}

interface Props {
    import: {
        id: number;
        source: string;
        entity: string;
        entity_description: string;
        original_filename: string;
        row_count: number;
        headers: string[];
        column_map: Record<string, string>;
        status: string;
        dry_run_summary: RunSummary | null;
        dry_run_at: string | null;
        commit_summary: RunSummary | null;
        committed_at: string | null;
    };
    fields: Field[];
    sample_rows: Record<string, string | number | null>[];
    value_maps: ValueMapEditor[];
}

type ValueMaps = Record<string, Record<string, string>>;

const initialValueMaps = (editors: ValueMapEditor[]): ValueMaps =>
    Object.fromEntries(editors.map((e) => [e.field, Object.fromEntries(e.values.map((v) => [v.raw, v.mapped ?? '']))]));

export default function DataMigrationShow({ import: upload, fields, sample_rows, value_maps }: Readonly<Props>) {
    const { t } = useTranslation();
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [columnMap, setColumnMap] = useState<Record<string, string>>({ ...upload.column_map });
    const [valueMaps, setValueMaps] = useState<ValueMaps>(() => initialValueMaps(value_maps));
    const [busy, setBusy] = useState(false);

    const savedValueMaps = useMemo(() => initialValueMaps(value_maps), [value_maps]);
    const dirty =
        JSON.stringify(Object.entries(columnMap).filter(([, v]) => v)) !== JSON.stringify(Object.entries(upload.column_map).filter(([, v]) => v)) ||
        JSON.stringify(valueMaps) !== JSON.stringify(savedValueMaps);

    const fieldLabels = Object.fromEntries(fields.map((f) => [f.field, f.label]));
    const firstRow = sample_rows[0] ?? {};

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Settings', href: '/admin/settings' },
        { title: 'Data Migration', href: '/admin/data-migration' },
        { title: upload.original_filename, href: `/admin/data-migration/${upload.id}` },
    ];

    const visit = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };

    const save = (then?: () => void) =>
        router.put(
            `/admin/data-migration/${upload.id}/mapping`,
            { column_map: columnMap, value_maps: valueMaps },
            {
                ...visit,
                onSuccess: (page) => {
                    const props = page.props as unknown as Props;
                    setValueMaps(initialValueMaps(props.value_maps));
                    then?.();
                },
            },
        );

    const dryRun = () => (dirty ? save(() => router.post(`/admin/data-migration/${upload.id}/dry-run`, {}, visit)) : router.post(`/admin/data-migration/${upload.id}/dry-run`, {}, visit));

    const commit = () => {
        if (confirm(t('Import :rows rows into ShulNET? Rows already imported are skipped.', { rows: upload.row_count }))) {
            router.post(`/admin/data-migration/${upload.id}/commit`, {}, visit);
        }
    };

    const destroy = () => {
        if (confirm(t('Delete this upload? Records already imported from it stay in ShulNET.'))) {
            router.delete(`/admin/data-migration/${upload.id}`);
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${t('Data Migration')}: ${upload.original_filename}`} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">{upload.original_filename}</h1>
                        <p className="mt-1 text-muted-foreground">
                            {t(upload.entity)} · {t(upload.source)} · {t(':count rows', { count: upload.row_count })} · <StatusBadge status={upload.status} />
                        </p>
                        <p className="mt-1 text-sm text-muted-foreground">{t(upload.entity_description)}</p>
                    </div>
                    <Button variant="outline" onClick={destroy}>
                        <Trash2 className="me-2 h-4 w-4" />
                        {t('Delete upload')}
                    </Button>
                </div>

                <FlashMessages />

                <Card>
                    <CardHeader>
                        <CardTitle>{t('1. Map columns')}</CardTitle>
                        <CardDescription>{t('Choose the column in your file that holds each field. Fields marked * are required.')}</CardDescription>
                    </CardHeader>
                    <CardContent>
                        {errors.column_map && <p className="mb-3 text-sm text-red-600">{errors.column_map}</p>}
                        <div className="grid gap-3 md:grid-cols-2">
                            {fields.map((field) => (
                                <div key={field.field}>
                                    <label htmlFor={`col-${field.field}`} className="text-sm font-medium">
                                        {t(field.label)}
                                        {field.required && <span className="text-red-600"> *</span>}
                                    </label>
                                    <select
                                        id={`col-${field.field}`}
                                        className={selectClass}
                                        value={columnMap[field.field] ?? ''}
                                        onChange={(e) => setColumnMap({ ...columnMap, [field.field]: e.target.value })}
                                    >
                                        <option value="">{t('— not imported —')}</option>
                                        {upload.headers.map((header) => (
                                            <option key={header} value={header}>{header}</option>
                                        ))}
                                    </select>
                                    <p className="mt-1 truncate text-xs text-muted-foreground">
                                        {columnMap[field.field] ? `${t('e.g.')} ${firstRow[columnMap[field.field]] ?? ''}` : (field.help && t(field.help))}
                                    </p>
                                </div>
                            ))}
                        </div>
                        <Button className="mt-4" variant="outline" disabled={busy || !dirty} onClick={() => save()}>
                            <Save className="me-2 h-4 w-4" />
                            {t('Save mapping')}
                        </Button>
                    </CardContent>
                </Card>

                {value_maps.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('2. Map values')}</CardTitle>
                            <CardDescription>{t('Match the values found in your file to ShulNET choices. Unmapped values are listed in the dry run.')}</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-6">
                            {value_maps.map((editor) => (
                                <div key={editor.field}>
                                    <h3 className="mb-2 font-medium">
                                        {t(fieldLabels[editor.field] ?? editor.field)} → {t(editor.label)}
                                        <span className="ms-2 text-xs font-normal text-muted-foreground">({t('column')} “{editor.column}”)</span>
                                    </h3>
                                    {editor.options.length === 0 && (
                                        <p className="mb-2 text-sm text-red-600">{t('There is nothing in ShulNET to map these to yet. Create it first, then reload this page.')}</p>
                                    )}
                                    <div className="grid gap-2 md:grid-cols-2">
                                        {editor.values.map((value) => (
                                            <div key={value.raw} className="flex items-center gap-2">
                                                <span className="w-1/2 truncate text-sm" title={value.raw}>
                                                    {value.raw} <span className="text-xs text-muted-foreground">×{value.count}</span>
                                                </span>
                                                <select
                                                    aria-label={value.raw}
                                                    className={selectClass}
                                                    value={valueMaps[editor.field]?.[value.raw] ?? ''}
                                                    onChange={(e) =>
                                                        setValueMaps({ ...valueMaps, [editor.field]: { ...valueMaps[editor.field], [value.raw]: e.target.value } })
                                                    }
                                                >
                                                    <option value="">{t('— not mapped —')}</option>
                                                    {editor.options.map((option) => (
                                                        <option key={option.value} value={option.value}>{t(option.label)}</option>
                                                    ))}
                                                </select>
                                            </div>
                                        ))}
                                    </div>
                                    {editor.truncated && <p className="mt-2 text-xs text-muted-foreground">{t('Only the first 200 values are shown.')}</p>}
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>{t(value_maps.length > 0 ? '3. Dry run and import' : '2. Dry run and import')}</CardTitle>
                        <CardDescription>
                            {t('A dry run does the whole import and then undoes it, so you see exactly what would happen. Import is available after a dry run with the current mapping.')}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <div className="flex flex-wrap gap-2">
                            <Button variant="outline" disabled={busy} onClick={dryRun}>
                                <FlaskConical className="me-2 h-4 w-4" />
                                {dirty ? t('Save mapping and dry run') : t('Dry run')}
                            </Button>
                            <Button disabled={busy || dirty || !upload.dry_run_at} onClick={commit}>
                                <Database className="me-2 h-4 w-4" />
                                {t('Import')}
                            </Button>
                            {busy && <span className="self-center text-sm text-muted-foreground">{t('Working… large files can take a few minutes.')}</span>}
                        </div>

                        {upload.dry_run_summary && (
                            <div>
                                <h3 className="mb-2 font-medium">
                                    {t('Dry run')} <span className="text-xs font-normal text-muted-foreground">{upload.dry_run_at && new Date(upload.dry_run_at).toLocaleString()}</span>
                                </h3>
                                <SummaryPanel summary={upload.dry_run_summary} fieldLabels={fieldLabels} />
                            </div>
                        )}

                        {upload.commit_summary && (
                            <div>
                                <h3 className="mb-2 font-medium">
                                    {t('Last import')} <span className="text-xs font-normal text-muted-foreground">{upload.committed_at && new Date(upload.committed_at).toLocaleString()}</span>
                                </h3>
                                <SummaryPanel summary={upload.commit_summary} fieldLabels={fieldLabels} />
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('First rows of the file')}</CardTitle>
                    </CardHeader>
                    <CardContent className="overflow-x-auto">
                        <table className="min-w-full text-xs">
                            <thead>
                                <tr className="border-b text-muted-foreground">
                                    {upload.headers.map((header) => (
                                        <th key={header} className="py-1 pe-3 text-start font-medium whitespace-nowrap">{header}</th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {sample_rows.map((row, index) => (
                                    <tr key={index} className="border-b last:border-0">
                                        {upload.headers.map((header) => (
                                            <td key={header} className="py-1 pe-3 whitespace-nowrap">{row[header] ?? ''}</td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
