import { Head, Link, useForm } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import FlashMessages from '@/components/seating/flash-messages';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';
import { type BreadcrumbItem } from '@/types';
import { Plus, Trash2 } from 'lucide-react';

interface Props {
    settings: { enabled: boolean; days: number[]; kinds: string[]; subject: string; text: boolean };
    kinds: { value: string; label: string }[];
    subjectFields: string[];
    templateId: number | null;
    emailReady: boolean;
    textReady: boolean;
}

type When = 'before' | 'on' | 'after';

interface Step {
    count: string;
    when: When;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Invoice Reminders', href: '/admin/invoice-reminders' },
];
const link = 'text-blue-600 hover:underline dark:text-blue-400';

const toStep = (days: number): Step => ({ count: String(Math.abs(days) || 1), when: days < 0 ? 'before' : days > 0 ? 'after' : 'on' });

function toDays({ count, when }: Step) {
    if (when === 'on') return 0;
    if (count === '') return '';
    return when === 'before' ? -Number(count) : Number(count);
}

export default function InvoiceReminders({ settings, kinds, subjectFields, templateId, emailReady, textReady }: Readonly<Props>) {
    const { t } = useTranslation();
    const form = useForm({
        enabled: settings.enabled,
        steps: settings.days.map(toStep),
        kinds: settings.kinds,
        subject: settings.subject,
        text: settings.text,
    });
    const { data, setData, processing } = form;
    const errors = form.errors as Record<string, string | undefined>;

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.transform(({ steps, ...rest }) => ({ ...rest, days: steps.map(toDays) }));
        form.put('/admin/invoice-reminders', { preserveScroll: true });
    };

    const setStep = (index: number, change: Partial<Step>) =>
        setData('steps', data.steps.map((step, i) => (i === index ? { ...step, ...change } : step)));

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Invoice Reminders')} />
            <div className="max-w-4xl space-y-6 p-4">
                <div>
                    <h1 className="text-2xl font-bold">{t('Invoice Reminders')}</h1>
                    <p className="text-muted-foreground">
                        {t('Email members about unpaid invoices. Each reminder goes out once per invoice, and stops when the invoice is paid or cancelled.')}
                    </p>
                </div>
                <FlashMessages />
                {!emailReady && (
                    <p className="rounded border border-yellow-300 bg-yellow-50 px-4 py-3 text-yellow-900 dark:border-yellow-900 dark:bg-yellow-900/20 dark:text-yellow-300">
                        {t('Email Settings are not filled in, so reminders may not reach anyone.')}
                    </p>
                )}

                <form onSubmit={submit} className="space-y-6">
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Schedule')}</CardTitle>
                            <CardDescription>{t('Reminders are sent once a day. Draft invoices and invoices that autopay will charge are left out.')}</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="flex items-center gap-2">
                                <Checkbox id="enabled" checked={data.enabled} onCheckedChange={(checked) => setData('enabled', checked === true)} />
                                <Label htmlFor="enabled">{t('Send invoice reminders')}</Label>
                            </div>

                            <div className="space-y-2">
                                {data.steps.map((step, i) => (
                                    <div key={i}>
                                        <div className="flex items-center gap-2">
                                            {step.when !== 'on' && (
                                                <Input
                                                    type="number"
                                                    min="1"
                                                    max={step.when === 'before' ? 90 : 730}
                                                    required
                                                    className="w-24"
                                                    aria-label={t('Days')}
                                                    value={step.count}
                                                    onChange={(e) => setStep(i, { count: e.target.value })}
                                                />
                                            )}
                                            <select
                                                className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                                                aria-label={t('When')}
                                                value={step.when}
                                                onChange={(e) => setStep(i, { when: e.target.value as When })}
                                            >
                                                <option value="before">{t('days before the due date')}</option>
                                                <option value="on">{t('On the due date')}</option>
                                                <option value="after">{t('days after the due date')}</option>
                                            </select>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                aria-label={t('Remove')}
                                                onClick={() => setData('steps', data.steps.filter((_, other) => other !== i))}
                                            >
                                                <Trash2 className="h-4 w-4" />
                                            </Button>
                                        </div>
                                        {errors[`days.${i}`] && <p className="mt-1 text-sm text-destructive">{errors[`days.${i}`]}</p>}
                                    </div>
                                ))}
                                {errors.days && <p className="text-sm text-destructive">{errors.days}</p>}
                                {data.steps.length < 12 && (
                                    <Button type="button" variant="outline" size="sm" onClick={() => setData('steps', [...data.steps, { count: '', when: 'after' }])}>
                                        <Plus className="me-2 h-4 w-4" />
                                        {t('Add a reminder')}
                                    </Button>
                                )}
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Invoice types')}</CardTitle>
                            <CardDescription>
                                {t('Send reminders for these invoices. To leave out one person, check "No invoice reminders" on their member record.')}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {kinds.map((kind) => (
                                <div key={kind.value} className="flex items-center gap-2">
                                    <Checkbox
                                        id={`kind-${kind.value}`}
                                        checked={data.kinds.includes(kind.value)}
                                        onCheckedChange={(checked) =>
                                            setData('kinds', checked === true ? [...data.kinds, kind.value] : data.kinds.filter((k) => k !== kind.value))
                                        }
                                    />
                                    <Label htmlFor={`kind-${kind.value}`} className="font-normal">
                                        {kind.label}
                                    </Label>
                                </div>
                            ))}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Email')}</CardTitle>
                            <CardDescription>
                                {t('The message is the "Invoice Reminder Email" template. Changing it needs the Settings permission.')}{' '}
                                {templateId && (
                                    <Link href={`/admin/pdf-templates/${templateId}/edit`} className={link}>
                                        {t('Edit the message')}
                                    </Link>
                                )}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-2">
                            <Label htmlFor="subject">{t('Subject')}</Label>
                            <Input id="subject" required maxLength={200} value={data.subject} onChange={(e) => setData('subject', e.target.value)} />
                            {errors.subject && <p className="text-sm text-destructive">{errors.subject}</p>}
                            <p className="text-xs break-words text-muted-foreground">
                                {t('You can use:')} {subjectFields.map((f) => `{{${f}}}`).join(' ')}
                            </p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Text message')}</CardTitle>
                            <CardDescription>
                                {textReady ? t('Texts go only to members who agreed to them.') : t('Text messages are not set up.')}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div className="flex items-center gap-2">
                                <Checkbox id="text" checked={data.text} onCheckedChange={(checked) => setData('text', checked === true)} />
                                <Label htmlFor="text">{t('Also send each reminder as a text')}</Label>
                            </div>
                        </CardContent>
                    </Card>

                    <Button type="submit" disabled={processing}>
                        {t('Save Settings')}
                    </Button>
                </form>
            </div>
        </AppLayout>
    );
}
