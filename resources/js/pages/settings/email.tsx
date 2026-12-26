import { useTranslation } from '@/hooks/use-translation';
import AppLayout from '@/layouts/app-layout';
import { Head, useForm, router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Separator } from '@/components/ui/separator';
import { Checkbox } from '@/components/ui/checkbox';
import WebhookFields from '@/components/email-delivery/webhook-fields';
import { type BreadcrumbItem } from '@/types';
import { useState } from 'react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { AlertCircle, CheckCircle2 } from 'lucide-react';

type EmailProvider = 'smtp' | 'mailgun' | 'sendgrid' | 'ses' | 'log';

interface EmailSettings {
    provider: EmailProvider;
    from_address: string;
    from_name: string;
    smtp_host?: string;
    smtp_port?: string;
    smtp_username?: string;
    smtp_password?: string;
    smtp_encryption?: string;
    mailgun_domain?: string;
    mailgun_secret?: string;
    mailgun_endpoint?: string;
    sendgrid_api_key?: string;
    ses_key?: string;
    ses_secret?: string;
    ses_region?: string;
    mailgun_webhook_signing_key?: string;
    sendgrid_webhook_public_key?: string;
    track_opens_clicks: boolean;
}

interface Props {
    settings: EmailSettings;
    webhookUrls: Record<'mailgun' | 'sendgrid', string>;
}

export default function EmailSettingsPage({ settings, webhookUrls }: Readonly<Props>) {
    const { t } = useTranslation();
    const [testEmail, setTestEmail] = useState('');
    const [isTesting, setIsTesting] = useState(false);
    const [dialogOpen, setDialogOpen] = useState(false);
    const [dialogMessage, setDialogMessage] = useState('');
    const [dialogType, setDialogType] = useState<'success' | 'error'>('success');


    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: 'System',
            href: '/dashboard',
        },
        {
            title: 'Settings',
            href: '/admin/settings',
        },
        {
            title: 'Email Settings',
            href: '/admin/email-settings',
        },
    ];
    const { data, setData, post, processing, errors } = useForm<EmailSettings>(settings);

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/admin/email-settings', {
            preserveScroll: true,
        });
    };

    const handleTestEmail = async () => {
        if (!testEmail) {
            setDialogType('error');
            setDialogMessage('Please enter an email address');
            setDialogOpen(true);
            return;
        }

        setIsTesting(true);
        try {
            const response = await fetch('/admin/email-settings/test', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                },
                credentials: 'same-origin',
                body: JSON.stringify({ email: testEmail }),
            });

            const result = await response.json();
            if (result.success) {
                setDialogType('success');
                setDialogMessage(result.message || 'Test email sent successfully');
            } else {
                setDialogType('error');
                setDialogMessage(result.message || 'Failed to send test email');
            }
            setDialogOpen(true);
        } catch (error) {
            console.error('Failed to send test email:', error);
            setDialogType('error');
            setDialogMessage(
                error instanceof Error 
                    ? `Failed to send test email: ${error.message}`
                    : 'Failed to send test email. Please check your email configuration.'
            );
            setDialogOpen(true);
        } finally {
            setIsTesting(false);
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Email Settings')} />

            <div className="py-12">
                <div className="mx-auto max-w-7xl sm:px-6 lg:px-8">
                    <form onSubmit={handleSubmit} className="space-y-6">
                        <Card>
                            <CardHeader>
                                <CardTitle>{t('Email Provider Configuration')}</CardTitle>
                                <CardDescription>
                                    {t('Configure your email sending provider for campaigns and notifications')}
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-6">
                                <div className="space-y-2">
                                    <Label htmlFor="provider">{t('Email Provider')}</Label>
                                    <Select
                                        value={data.provider}
                                        onValueChange={(value: EmailProvider) => setData('provider', value)}
                                    >
                                        <SelectTrigger>
                                            <SelectValue placeholder={t('Select provider')} />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="smtp">{t('SMTP')}</SelectItem>
                                            <SelectItem value="mailgun">{t('Mailgun')}</SelectItem>
                                            <SelectItem value="sendgrid">{t('SendGrid')}</SelectItem>
                                            <SelectItem value="ses">{t('AWS SES')}</SelectItem>
                                            <SelectItem value="log">{t('Log (Testing)')}</SelectItem>
                                        </SelectContent>
                                    </Select>
                                    {errors.provider && (
                                        <p className="text-sm text-red-600">{errors.provider}</p>
                                    )}
                                </div>

                                <Separator />

                                <div className="grid gap-4 md:grid-cols-2">
                                    <div className="space-y-2">
                                        <Label htmlFor="from_address">{t('From Email Address')}</Label>
                                        <Input
                                            id="from_address"
                                            type="email"
                                            value={data.from_address || ''}
                                            onChange={(e) => setData('from_address', e.target.value)}
                                            placeholder="noreply@example.com"
                                        />
                                        {errors.from_address && (
                                            <p className="text-sm text-red-600">{errors.from_address}</p>
                                        )}
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="from_name">{t('From Name')}</Label>
                                        <Input
                                            id="from_name"
                                            type="text"
                                            value={data.from_name || ''}
                                            onChange={(e) => setData('from_name', e.target.value)}
                                            placeholder={t('Your Organization')}
                                        />
                                        {errors.from_name && (
                                            <p className="text-sm text-red-600">{errors.from_name}</p>
                                        )}
                                    </div>
                                </div>

                                {data.provider === 'smtp' && (
                                    <>
                                        <Separator />
                                        <div className="space-y-4">
                                            <h3 className="text-lg font-medium">{t('SMTP Configuration')}</h3>
                                            <div className="grid gap-4 md:grid-cols-2">
                                                <div className="space-y-2">
                                                    <Label htmlFor="smtp_host">{t('SMTP Host')}</Label>
                                                    <Input
                                                        id="smtp_host"
                                                        type="text"
                                                        value={data.smtp_host || ''}
                                                        onChange={(e) => setData('smtp_host', e.target.value)}
                                                        placeholder="smtp.example.com"
                                                    />
                                                    {errors.smtp_host && (
                                                        <p className="text-sm text-red-600">{errors.smtp_host}</p>
                                                    )}
                                                </div>

                                                <div className="space-y-2">
                                                    <Label htmlFor="smtp_port">{t('SMTP Port')}</Label>
                                                    <Input
                                                        id="smtp_port"
                                                        type="text"
                                                        value={data.smtp_port || ''}
                                                        onChange={(e) => setData('smtp_port', e.target.value)}
                                                        placeholder="587"
                                                    />
                                                    {errors.smtp_port && (
                                                        <p className="text-sm text-red-600">{errors.smtp_port}</p>
                                                    )}
                                                </div>

                                                <div className="space-y-2">
                                                    <Label htmlFor="smtp_username">{t('SMTP Username')}</Label>
                                                    <Input
                                                        id="smtp_username"
                                                        type="text"
                                                        value={data.smtp_username || ''}
                                                        onChange={(e) => setData('smtp_username', e.target.value)}
                                                    />
                                                    {errors.smtp_username && (
                                                        <p className="text-sm text-red-600">{errors.smtp_username}</p>
                                                    )}
                                                </div>

                                                <div className="space-y-2">
                                                    <Label htmlFor="smtp_password">{t('SMTP Password')}</Label>
                                                    <Input
                                                        id="smtp_password"
                                                        type="password"
                                                        value={data.smtp_password || ''}
                                                        onChange={(e) => setData('smtp_password', e.target.value)}
                                                        placeholder={data.smtp_password === '••••••••' ? '••••••••' : ''}
                                                    />
                                                    {errors.smtp_password && (
                                                        <p className="text-sm text-red-600">{errors.smtp_password}</p>
                                                    )}
                                                </div>

                                                <div className="space-y-2">
                                                    <Label htmlFor="smtp_encryption">{t('Encryption')}</Label>
                                                    <Select
                                                        value={data.smtp_encryption || 'tls'}
                                                        onValueChange={(value) => setData('smtp_encryption', value)}
                                                    >
                                                        <SelectTrigger>
                                                            <SelectValue />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            <SelectItem value="tls">{t('TLS')}</SelectItem>
                                                            <SelectItem value="ssl">{t('SSL')}</SelectItem>
                                                            <SelectItem value="none">{t('None')}</SelectItem>
                                                        </SelectContent>
                                                    </Select>
                                                    {errors.smtp_encryption && (
                                                        <p className="text-sm text-red-600">{errors.smtp_encryption}</p>
                                                    )}
                                                </div>
                                            </div>
                                        </div>
                                    </>
                                )}

                                {data.provider === 'mailgun' && (
                                    <>
                                        <Separator />
                                        <div className="space-y-4">
                                            <h3 className="text-lg font-medium">{t('Mailgun Configuration')}</h3>
                                            <div className="grid gap-4 md:grid-cols-2">
                                                <div className="space-y-2">
                                                    <Label htmlFor="mailgun_domain">{t('Mailgun Domain')}</Label>
                                                    <Input
                                                        id="mailgun_domain"
                                                        type="text"
                                                        value={data.mailgun_domain || ''}
                                                        onChange={(e) => setData('mailgun_domain', e.target.value)}
                                                        placeholder="mg.example.com"
                                                    />
                                                    {errors.mailgun_domain && (
                                                        <p className="text-sm text-red-600">{errors.mailgun_domain}</p>
                                                    )}
                                                </div>

                                                <div className="space-y-2">
                                                    <Label htmlFor="mailgun_secret">{t('Mailgun API Key')}</Label>
                                                    <Input
                                                        id="mailgun_secret"
                                                        type="password"
                                                        value={data.mailgun_secret || ''}
                                                        onChange={(e) => setData('mailgun_secret', e.target.value)}
                                                        placeholder={data.mailgun_secret === '••••••••' ? '••••••••' : ''}
                                                    />
                                                    {errors.mailgun_secret && (
                                                        <p className="text-sm text-red-600">{errors.mailgun_secret}</p>
                                                    )}
                                                </div>

                                                <div className="space-y-2">
                                                    <Label htmlFor="mailgun_endpoint">{t('Mailgun Endpoint (Optional)')}</Label>
                                                    <Input
                                                        id="mailgun_endpoint"
                                                        type="text"
                                                        value={data.mailgun_endpoint || ''}
                                                        onChange={(e) => setData('mailgun_endpoint', e.target.value)}
                                                        placeholder="api.mailgun.net"
                                                    />
                                                    {errors.mailgun_endpoint && (
                                                        <p className="text-sm text-red-600">{errors.mailgun_endpoint}</p>
                                                    )}
                                                </div>
                                            </div>
                                            <WebhookFields
                                                provider="mailgun"
                                                webhookUrl={webhookUrls.mailgun}
                                                value={data.mailgun_webhook_signing_key || ''}
                                                onChange={(value) => setData('mailgun_webhook_signing_key', value)}
                                                error={errors.mailgun_webhook_signing_key}
                                            />
                                        </div>
                                    </>
                                )}

                                {data.provider === 'sendgrid' && (
                                    <>
                                        <Separator />
                                        <div className="space-y-4">
                                            <h3 className="text-lg font-medium">{t('SendGrid Configuration')}</h3>
                                            <div className="space-y-2">
                                                <Label htmlFor="sendgrid_api_key">{t('SendGrid API Key')}</Label>
                                                <Input
                                                    id="sendgrid_api_key"
                                                    type="password"
                                                    value={data.sendgrid_api_key || ''}
                                                    onChange={(e) => setData('sendgrid_api_key', e.target.value)}
                                                    placeholder={data.sendgrid_api_key === '••••••••' ? '••••••••' : ''}
                                                />
                                                {errors.sendgrid_api_key && (
                                                    <p className="text-sm text-red-600">{errors.sendgrid_api_key}</p>
                                                )}
                                            </div>
                                            <WebhookFields
                                                provider="sendgrid"
                                                webhookUrl={webhookUrls.sendgrid}
                                                value={data.sendgrid_webhook_public_key || ''}
                                                onChange={(value) => setData('sendgrid_webhook_public_key', value)}
                                                error={errors.sendgrid_webhook_public_key}
                                            />
                                        </div>
                                    </>
                                )}

                                {(data.provider === 'mailgun' || data.provider === 'sendgrid') && (
                                    <div className="flex items-start gap-3">
                                        <Checkbox
                                            id="track_opens_clicks"
                                            className="mt-1"
                                            checked={data.track_opens_clicks}
                                            onCheckedChange={(on) => setData('track_opens_clicks', on === true)}
                                        />
                                        <div>
                                            <Label htmlFor="track_opens_clicks">{t('Track opens and clicks in campaign emails')}</Label>
                                            <p className="text-sm text-muted-foreground">
                                                {t('Privacy: this records which members open a campaign email or click its links, and your mail provider sees it too. Consider telling your members. Invoices, reminders and other emails are never included in these statistics.')}
                                            </p>
                                        </div>
                                    </div>
                                )}

                                {data.provider === 'ses' && (
                                    <>
                                        <Separator />
                                        <div className="space-y-4">
                                            <h3 className="text-lg font-medium">{t('AWS SES Configuration')}</h3>
                                            <div className="grid gap-4 md:grid-cols-2">
                                                <div className="space-y-2">
                                                    <Label htmlFor="ses_key">{t('AWS Access Key ID')}</Label>
                                                    <Input
                                                        id="ses_key"
                                                        type="text"
                                                        value={data.ses_key || ''}
                                                        onChange={(e) => setData('ses_key', e.target.value)}
                                                    />
                                                    {errors.ses_key && (
                                                        <p className="text-sm text-red-600">{errors.ses_key}</p>
                                                    )}
                                                </div>

                                                <div className="space-y-2">
                                                    <Label htmlFor="ses_secret">{t('AWS Secret Access Key')}</Label>
                                                    <Input
                                                        id="ses_secret"
                                                        type="password"
                                                        value={data.ses_secret || ''}
                                                        onChange={(e) => setData('ses_secret', e.target.value)}
                                                        placeholder={data.ses_secret === '••••••••' ? '••••••••' : ''}
                                                    />
                                                    {errors.ses_secret && (
                                                        <p className="text-sm text-red-600">{errors.ses_secret}</p>
                                                    )}
                                                </div>

                                                <div className="space-y-2">
                                                    <Label htmlFor="ses_region">{t('AWS Region')}</Label>
                                                    <Input
                                                        id="ses_region"
                                                        type="text"
                                                        value={data.ses_region || ''}
                                                        onChange={(e) => setData('ses_region', e.target.value)}
                                                        placeholder="us-east-1"
                                                    />
                                                    {errors.ses_region && (
                                                        <p className="text-sm text-red-600">{errors.ses_region}</p>
                                                    )}
                                                </div>
                                            </div>
                                        </div>
                                    </>
                                )}

                                {data.provider === 'log' && (
                                    <>
                                        <Separator />
                                        <div className="rounded-lg bg-yellow-50 p-4">
                                            <p className="text-sm text-yellow-800">
                                                {t('Log provider is for testing only. Emails will be logged to storage/logs/laravel.log instead of being sent.')}
                                            </p>
                                        </div>
                                    </>
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>{t('Test Email')}</CardTitle>
                                <CardDescription>
                                    {t('Send a test email to verify your configuration')}
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <div className="flex gap-2">
                                    <Input
                                        type="email"
                                        placeholder="test@example.com"
                                        value={testEmail}
                                        onChange={(e) => setTestEmail(e.target.value)}
                                        className="flex-1"
                                    />
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={handleTestEmail}
                                        disabled={isTesting}
                                    >
                                        {isTesting ? 'Sending...' : 'Send Test Email'}
                                    </Button>
                                </div>
                            </CardContent>
                        </Card>

                        <div className="flex justify-end">
                            <Button type="submit" disabled={processing}>
                                {processing ? 'Saving...' : 'Save Settings'}
                            </Button>
                        </div>
                    </form>
                </div>
            </div>

            <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            {dialogType === 'success' ? (
                                <CheckCircle2 className="h-5 w-5 text-green-600" />
                            ) : (
                                <AlertCircle className="h-5 w-5 text-red-600" />
                            )}
                            {dialogType === 'success' ? 'Success' : 'Error'}
                        </DialogTitle>
                        <DialogDescription className="pt-2">
                            {dialogMessage}
                        </DialogDescription>
                    </DialogHeader>
                    <div className="flex justify-end">
                        <Button onClick={() => setDialogOpen(false)}>
                            {t('Close')}
                        </Button>
                    </div>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
