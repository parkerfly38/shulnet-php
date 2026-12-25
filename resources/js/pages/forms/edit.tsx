import { useTranslation } from '@/hooks/use-translation';
import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import FormBuilder, { type FormField } from '@/components/form-builder';
import FormRenderer from '@/components/form-renderer';
import SheetSettings, { slotDrafts } from '@/components/sign-ups/sheet-settings';
import { type SheetOptions, type Slot } from '@/components/sign-ups/types';
import { type BreadcrumbItem } from '@/types';
import { Save, Eye } from 'lucide-react';

interface Form {
    id: number;
    name: string;
    description: string | null;
    schema: FormField[];
    is_active: boolean;
    is_sign_up: boolean;
    gl_account_id: number | null;
    reminder_days: number | null;
    note_id: number | null;
}

interface Props extends SheetOptions {
    form: Form;
    slots: (Slot & { is_taken: boolean })[];
}

export default function EditForm({ form, slots, glAccounts, careAlerts }: Readonly<Props>) {
    const { t } = useTranslation();
    const [showPreview, setShowPreview] = useState(false);
    const { data, setData, put, processing, errors } = useForm({
        name: form.name,
        description: form.description || '',
        schema: form.schema,
        is_active: form.is_active,
        is_sign_up: form.is_sign_up,
        slots: slotDrafts(slots),
        gl_account_id: form.gl_account_id,
        reminder_days: form.reminder_days === null ? '' : String(form.reminder_days),
        note_id: form.note_id,
    });

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Dashboard', href: '/dashboard' },
        { title: 'Forms', href: '/admin/forms' },
        { title: form.name, href: `/admin/forms/${form.id}` },
        { title: 'Edit', href: `/admin/forms/${form.id}/edit` },
    ];

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        put(`/admin/forms/${form.id}`);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${t('Edit')} ${form.name}`} />

            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <div className="flex justify-between items-center">
                    <h1 className="text-3xl font-bold">{data.is_sign_up ? t('Edit Sign-up Sheet') : t('Edit Form')}</h1>
                    <div className="flex gap-2">
                        {/* A sheet's preview would only show its extra questions. */}
                        {!data.is_sign_up && <Button
                            type="button"
                            variant="outline"
                            onClick={() => setShowPreview(!showPreview)}
                        >
                            <Eye className="w-4 h-4 me-2" />
                            {showPreview ? 'Hide' : 'Show'} Preview
                        </Button>}
                        <Button type="button" onClick={handleSubmit} disabled={processing || (data.is_sign_up ? data.slots.length === 0 : data.schema.length === 0)}>
                            <Save className="w-4 h-4 me-2" />
                            {t('Save Changes')}
                        </Button>
                    </div>
                </div>

                {/* The save button is at the top, and what needs fixing can be far below it. */}
                {Object.keys(errors).length > 0 && (
                    <p role="alert" className="rounded border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-900/20 dark:text-red-400">
                        {t('Not saved. Fix this first:')} {Object.values(errors)[0]}
                    </p>
                )}

                <form onSubmit={handleSubmit} className={`grid grid-cols-1 gap-6 ${data.is_sign_up ? 'max-w-4xl' : 'lg:grid-cols-2'}`}>
                    <div className="space-y-6">
                        <Card>
                            <CardHeader>
                                <CardTitle>{t('Form Details')}</CardTitle>
                                <CardDescription>{t('Basic information about your form')}</CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div>
                                    <Label htmlFor="name">{t('Form Name')}</Label>
                                    <Input
                                        id="name"
                                        value={data.name}
                                        onChange={(e) => setData('name', e.target.value)}
                                        required
                                    />
                                    {errors.name && <p className="text-sm text-red-600">{errors.name}</p>}
                                </div>

                                <div>
                                    <Label htmlFor="description">{t('Description (optional)')}</Label>
                                    <Textarea
                                        id="description"
                                        value={data.description}
                                        onChange={(e) => setData('description', e.target.value)}
                                        rows={3}
                                    />
                                    {errors.description && <p className="text-sm text-red-600">{errors.description}</p>}
                                </div>

                                <div className="flex items-center gap-2">
                                    <Checkbox
                                        id="is_active"
                                        checked={data.is_active}
                                        onCheckedChange={(checked) => setData('is_active', checked as boolean)}
                                    />
                                    <Label htmlFor="is_active">{data.is_sign_up ? t('Sheet is open to members') : t('Form is active and accepting submissions')}</Label>
                                </div>
                            </CardContent>
                        </Card>

                        {data.is_sign_up && (
                            <SheetSettings
                                value={data}
                                onChange={(changes) => setData({ ...data, ...changes })}
                                errors={errors as Record<string, string>}
                                glAccounts={glAccounts}
                                careAlerts={careAlerts}
                            />
                        )}

                        <Card>
                            <CardHeader>
                                <CardTitle>{data.is_sign_up ? t('Questions (optional)') : t('Form Fields')}</CardTitle>
                                <CardDescription>
                                    {data.is_sign_up
                                        ? t('Anything else to ask, such as dietary notes. Members are signed in, so there is no need to ask for a name.')
                                        : t('Add and configure fields for your form')}
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <FormBuilder
                                    value={data.schema}
                                    onChange={(schema) => setData('schema', schema)}
                                />
                            </CardContent>
                        </Card>
                    </div>

                    {showPreview && !data.is_sign_up && (
                        <div className="lg:sticky lg:top-4 lg:h-fit">
                            <Card>
                                <CardHeader>
                                    <CardTitle>{t('Preview')}</CardTitle>
                                    <CardDescription>
                                        {t('This is how your form will appear to users')}
                                    </CardDescription>
                                </CardHeader>
                                <CardContent>
                                    {data.schema.length === 0 ? (
                                        <p className="text-center text-gray-500 py-8">
                                            {t('Add fields to see the preview')}
                                        </p>
                                    ) : (
                                        <div className="space-y-4">
                                            <div>
                                                <h2 className="text-2xl font-bold mb-2">{data.name || 'Untitled Form'}</h2>
                                                {data.description && (
                                                    <p className="text-gray-600 dark:text-gray-400 mb-6">
                                                        {data.description}
                                                    </p>
                                                )}
                                            </div>
                                            <FormRenderer fields={data.schema} />
                                            <Button type="button" className="w-full" disabled>
                                                Submit (Preview Only)
                                            </Button>
                                        </div>
                                    )}
                                </CardContent>
                            </Card>
                        </div>
                    )}
                </form>
            </div>
        </AppLayout>
    );
}
