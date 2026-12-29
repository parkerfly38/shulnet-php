import { useModules } from '@/hooks/use-modules';
import { useTranslation } from '@/hooks/use-translation';
import React, { useEffect, useMemo, useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Checkbox } from '@/components/ui/checkbox';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Settings as SettingsIcon, Save } from 'lucide-react';
import { BreadcrumbItem } from '@/types';

interface Setting {
    id: number;
    key: string;
    value: string | null;
    group: string;
    type: string;
    description: string | null;
}

interface Props {
    settings: {
        [group: string]: Setting[];
    };
    websitePages?: { slug: string; title: string }[];
}

// Settings that have their own pages, with the module each belongs to.
const OTHER_PAGES: { title: string; href: string; module?: string }[] = [
    { title: 'Modules', href: '/admin/modules' },
    { title: 'Email Settings', href: '/admin/email-settings' },
    { title: 'Membership Billing', href: '/admin/settings/membership-billing', module: 'membership' },
    { title: 'Invoice Reminders', href: '/admin/invoice-reminders', module: 'invoices' },
    { title: 'Yahrzeit Reminders', href: '/admin/yahrzeit-reminders', module: 'yahrzeits' },
    { title: 'Service Schedule', href: '/admin/service-schedule', module: 'service_schedule' },
    { title: 'Member Directory', href: '/admin/member-directory', module: 'member_directory' },
    { title: 'Lobby Display', href: '/admin/lobby-display', module: 'lobby_display' },
];

// Select items can't have an empty value, so "no home page" uses this stand-in.
const NO_HOME_PAGE = '__welcome__';

// A short label per setting, plus help text where the stored description is blank or too technical.
const SETTING_LABELS: Record<string, { label: string; help?: string }> = {
    // General
    site_name: { label: 'Synagogue Name', help: 'Shown on letters, invoices, emails and printouts.' },
    site_timezone: { label: 'Time Zone' },
    payment_processor: { label: 'Payment Processor', help: 'Which service members use to pay invoices online. Choose None to turn online payments off; members then see no Pay buttons.' },
    currency: { label: 'Currency', help: 'Used for invoices and financial reports.' },
    stripe_public_key: { label: 'Stripe Publishable Key', help: 'Starts with pk_. Found in your Stripe dashboard under Developers → API keys.' },
    stripe_secret_key: { label: 'Stripe Secret Key', help: 'Starts with sk_. Keep this private.' },
    stripe_webhook_secret: { label: 'Stripe Webhook Signing Secret', help: 'Needed for bank payments. In Stripe, add a webhook endpoint for /webhooks/stripe on this site with the events payment_intent.succeeded, payment_intent.payment_failed, payment_intent.canceled and charge.dispute.created, then paste its signing secret (whsec_...).' },
    ach_enabled: { label: 'Bank Account Payments (ACH)', help: 'Let members and donors pay from a bank account, which costs less than a card. Works with Stripe (ACH Direct Debit) and Authorize.Net (eCheck); turn it on in your processor account first. Bank payments show as Pending for a few business days until they clear.' },
    autopay_retry_days: { label: 'Autopay Retry Days', help: 'How many days to wait before each retry of a failed autopay charge, separated by commas. "3,7" tries again after 3 days, then 7 days after that, then emails the member and flags the invoice. Leave blank for no retries. Bank accounts are retried at most twice.' },
    authorize_net_api_login_id: { label: 'Authorize.Net API Login ID' },
    authorize_net_transaction_key: { label: 'Authorize.Net Transaction Key' },
    authorize_net_environment: { label: 'Authorize.Net Mode', help: "Use Sandbox for testing and Live for real payments. Currently read from the server's .env file, not this page." },
    paypal_client_id: { label: 'PayPal Client ID' },
    paypal_secret: { label: 'PayPal Secret' },
    paypal_mode: { label: 'PayPal Mode', help: "Use Sandbox for testing and Live for real payments. Currently read from the server's .env file, not this page." },

    // Jewish calendar
    jewish_calendar_location: { label: 'Calendar Location', help: 'Diaspora or Israel. Affects holiday dates and Torah readings.' },
    site_latitude: { label: 'Latitude', help: 'For zmanim, candle lighting and havdalah, such as 40.7128. In Google Maps, right-click your building to see its latitude and longitude. Also check the Time Zone setting.' },
    site_longitude: { label: 'Longitude', help: 'Such as -74.0060. Longitudes in the Americas are negative.' },
    torah_reading_cycle: { label: 'Torah Reading Cycle', help: 'Annual reads the full parashah each week; triennial reads a third of it.' },
    shabbat_candle_lighting_offset: { label: 'Candle Lighting (minutes before sunset)' },
    havdalah_offset: { label: 'Havdalah (minutes after sunset)' },
    honor_reminder_text: { label: 'Text Torah Honor Reminders', help: 'Also text the reminder to honorees who agreed to texts. Needs text messages set up under Integrations.' },
    honor_reminder_days_before: { label: 'Torah Honor Reminder (days before)', help: 'How many days before the service honorees are emailed a reminder. Enter 0 to turn automatic reminders off.' },

    // Templates
    email_header_color: { label: 'Email Header Color' },
    email_footer_text: { label: 'Email Footer Text' },
    pdf_header_logo_url: { label: 'PDF Logo URL', help: 'Web address of the logo shown at the top of PDF documents.' },
    pdf_footer_text: { label: 'PDF Footer Text' },

    // Integrations
    zoom_enabled: { label: 'Enable Zoom', help: 'Create Zoom meetings for online events and meetings.' },
    zoom_account_id: { label: 'Zoom Account ID', help: 'From your Zoom Server-to-Server OAuth app.' },
    zoom_client_id: { label: 'Zoom Client ID', help: 'From your Zoom Server-to-Server OAuth app.' },
    zoom_client_secret: { label: 'Zoom Client Secret', help: 'From your Zoom Server-to-Server OAuth app. Keep this private.' },
    sms_enabled: { label: 'Enable Text Messages', help: 'Until this is on, no texts are sent.' },
    sms_twilio_account_sid: { label: 'Twilio Account SID', help: 'On the home page of the Twilio console. Starts with AC.' },
    sms_twilio_auth_token: { label: 'Twilio Auth Token', help: 'Beside the Account SID. Keep this private.' },
    sms_from: { label: 'Twilio Number', help: 'The number texts come from, such as +12125550123, or a messaging service SID starting with MG.' },
    sms_country_code: { label: 'Country Code', help: 'For phone numbers written without one: 1 for the US and Canada, 972 for Israel.' },
    sms_quiet_start: { label: 'Quiet Hours Start', help: 'No texts go out during quiet hours. Ones written then wait until they end. Leave both times blank for none.' },
    sms_quiet_end: { label: 'Quiet Hours End', help: 'Texts held during quiet hours go out at this time.' },
    zoom_user_id: { label: 'Zoom User', help: 'Enter "me" to host meetings as the account owner, or the email or user ID of another Zoom user.' },

    // Website content
    asset_storage_provider: { label: 'Image & File Storage', help: 'Where uploaded images and files for web pages are kept.' },
    html_publish_destination: { label: 'Publish Web Pages To' },
    html_publish_s3_bucket: { label: 'Amazon S3 Bucket' },
    html_publish_s3_path: { label: 'Amazon S3 Folder (optional)' },
    html_publish_azure_container: { label: 'Azure Container' },
    html_publish_azure_path: { label: 'Azure Folder (optional)' },
    website_home_page: { label: 'Website Home Page', help: 'The published page visitors see at your home address. Choose the welcome screen to keep the ShulNET sign-in page there.' },
    website_path_prefix: { label: 'Website Folder (optional)', help: 'Leave blank to serve pages at /about. Enter a name such as "site" to serve them at /site/about instead.' },
};

// Subheadings inside a group's card, shown above the first setting whose key starts with the prefix.
const SUBSECTIONS: { prefix: string; title: string; help?: string }[] = [
    {
        prefix: 'zoom_',
        title: 'Zoom',
        help: 'Creates Zoom meetings for online events and committee meetings. Enter the credentials from a Server-to-Server OAuth app in the Zoom Marketplace.',
    },
    {
        prefix: 'sms_',
        title: 'Text Messages (Twilio)',
        help: 'Texts members who agreed to them. In Twilio, set your number or messaging service to send incoming messages to /webhooks/twilio/incoming on this site, so that STOP and START are recorded here. US numbers must also be registered with Twilio (A2P 10DLC) before carriers deliver their texts.',
    },
];

function subsectionFor(key: string) {
    return SUBSECTIONS.find((s) => key.startsWith(s.prefix));
}

function timeZoneOptions(current: string) {
    let zones: string[] = [];
    try {
        zones = (Intl as unknown as { supportedValuesOf?: (k: string) => string[] }).supportedValuesOf?.('timeZone') ?? [];
    } catch {
        zones = [];
    }
    if (current && !zones.includes(current)) zones = [current, ...zones];
    return zones.map((z) => ({ value: z, label: z.replaceAll('_', ' ') }));
}

const ACRONYMS: Record<string, string> = { smtp: 'SMTP', pdf: 'PDF', url: 'URL', api: 'API', id: 'ID', html: 'HTML', s3: 'S3' };

// Fallback for settings added later without a label: "smtp_host" → "SMTP Host".
function humanize(key: string) {
    return key.split('_').map((w) => ACRONYMS[w] ?? w.charAt(0).toUpperCase() + w.slice(1)).join(' ');
}

export default function SettingsIndex({ settings: initialSettings, websitePages = [] }: Readonly<Props>) {
    const { t } = useTranslation();
    const { isModuleOn } = useModules();

    // Links like /admin/settings#site_name jump straight to that field.
    useEffect(() => {
        const field = window.location.hash ? document.getElementById(decodeURIComponent(window.location.hash.slice(1))) : null;
        if (field) {
            field.scrollIntoView({ block: 'center' });
            field.focus({ preventScroll: true });
        }
    }, []);
    const breadcrumbs: BreadcrumbItem[] = useMemo(() => [
        { title: 'System', href: '/dashboard' },
        { title: 'Settings', href: '/admin/settings' },
    ], []);

    // Convert settings object to form data
    const settingsData: { [key: string]: string } = {};
    Object.values(initialSettings).flat().forEach((setting) => {
        settingsData[setting.key] = setting.value || '';
    });

    const { data, setData, put, processing, errors } = useForm({
        settings: settingsData,
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        put('/admin/settings');
    };

    const updateSetting = (key: string, value: string) => {
        setData('settings', {
            ...data.settings,
            [key]: value,
        });
    };

    const renderSettingInput = (setting: Setting) => {
        const value = data.settings[setting.key] || '';

        switch (setting.type) {
            case 'textarea':
                return (
                    <Textarea
                        id={setting.key}
                        value={value}
                        onChange={(e) => updateSetting(setting.key, e.target.value)}
                        rows={3}
                    />
                );
            
            case 'select':
                let options: { value: string; label: string }[] = [];
                
                if (setting.key === 'payment_processor') {
                    options = [
                        { value: 'none', label: 'None (online payments off)' },
                        { value: 'stripe', label: 'Stripe' },
                        { value: 'authorize_net', label: 'Authorize.Net' },
                        { value: 'paypal', label: 'PayPal' },
                    ];
                } else if (setting.key === 'jewish_calendar_location') {
                    options = [
                        { value: 'diaspora', label: 'Diaspora' },
                        { value: 'israel', label: 'Israel' },
                    ];
                } else if (setting.key === 'torah_reading_cycle') {
                    options = [
                        { value: 'annual', label: 'Annual (Full Torah)' },
                        { value: 'triennial', label: 'Triennial Cycle' },
                    ];
                } else if (setting.key === 'currency') {
                    options = [
                        { value: 'USD', label: 'USD ($) - US Dollar' },
                        { value: 'EUR', label: 'EUR (€) - Euro' },
                        { value: 'GBP', label: 'GBP (£) - British Pound' },
                        { value: 'CAD', label: 'CAD ($) - Canadian Dollar' },
                        { value: 'AUD', label: 'AUD ($) - Australian Dollar' },
                        { value: 'ILS', label: 'ILS (₪) - Israeli Shekel' },
                        { value: 'JPY', label: 'JPY (¥) - Japanese Yen' },
                        { value: 'CHF', label: 'CHF (Fr) - Swiss Franc' },
                        { value: 'CNY', label: 'CNY (¥) - Chinese Yuan' },
                        { value: 'INR', label: 'INR (₹) - Indian Rupee' },
                        { value: 'SGD', label: 'SGD (S$) - Singapore Dollar' },
                        { value: 'ARS', label: 'ARS ($) - Argentine Peso' },
                        { value: 'ZAR', label: 'ZAR (R) - South African Rand' },
                    ];
                } else if (setting.key === 'smtp_encryption') {
                    options = [
                        { value: 'tls', label: 'TLS' },
                        { value: 'ssl', label: 'SSL' },
                        { value: 'none', label: 'None' },
                    ];
                } else if (setting.key === 'asset_storage_provider') {
                    options = [
                        { value: 'local', label: 'Local Server' },
                        { value: 'cloudflare', label: 'CloudFlare R2' },
                        { value: 's3', label: 'Amazon S3' },
                        { value: 'azure', label: 'Azure Blob Storage' },
                    ];
                } else if (setting.key === 'site_timezone') {
                    options = timeZoneOptions(value);
                } else if (setting.key === 'authorize_net_environment' || setting.key === 'paypal_mode') {
                    options = [
                        { value: 'sandbox', label: 'Sandbox (testing)' },
                        { value: 'production', label: 'Live (real payments)' },
                    ];
                } else if (setting.key === 'website_home_page') {
                    options = [
                        { value: NO_HOME_PAGE, label: t('Welcome screen (no home page)') },
                        ...websitePages.map((p) => ({ value: p.slug, label: p.title })),
                    ];
                    if (value && !websitePages.some((p) => p.slug === value)) {
                        options.push({ value, label: t(':page (not published)', { page: value }) });
                    }
                    return (
                        <Select value={value || NO_HOME_PAGE} onValueChange={(val) => updateSetting(setting.key, val === NO_HOME_PAGE ? '' : val)}>
                            <SelectTrigger id={setting.key}>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {options.map((option) => (
                                    <SelectItem key={option.value} value={option.value}>
                                        {option.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    );
                } else if (setting.key === 'html_publish_destination') {
                    options = [
                        { value: 'local', label: 'Local Server (public/published)' },
                        { value: 's3', label: 'Amazon S3 Static Website' },
                        { value: 'azure', label: 'Azure Static Website' },
                        { value: 'zip', label: 'Download as ZIP' },
                    ];
                }

                return (
                    <Select value={value} onValueChange={(val) => updateSetting(setting.key, val)}>
                        <SelectTrigger>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {options.map((option) => (
                                <SelectItem key={option.value} value={option.value}>
                                    {option.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                );
            
            case 'password':
                return (
                    <Input
                        id={setting.key}
                        type="password"
                        value={value}
                        onChange={(e) => updateSetting(setting.key, e.target.value)}
                        placeholder="••••••••"
                    />
                );
            
            case 'time':
                return (
                    <Input
                        id={setting.key}
                        type="time"
                        className="w-36"
                        value={value}
                        onChange={(e) => updateSetting(setting.key, e.target.value)}
                    />
                );

            case 'email':
                return (
                    <Input
                        id={setting.key}
                        type="email"
                        value={value}
                        onChange={(e) => updateSetting(setting.key, e.target.value)}
                    />
                );
            
            case 'color':
                return (
                    <div className="flex gap-2">
                        <Input
                            id={setting.key}
                            type="color"
                            value={value}
                            onChange={(e) => updateSetting(setting.key, e.target.value)}
                            className="w-20 h-10"
                        />
                        <Input
                            type="text"
                            value={value}
                            onChange={(e) => updateSetting(setting.key, e.target.value)}
                            placeholder="#1e40af"
                        />
                    </div>
                );
            
            case 'boolean':
                return (
                    <div className="flex items-center gap-2">
                        <Checkbox
                            id={setting.key}
                            checked={value === 'true'}
                            onCheckedChange={(checked) => updateSetting(setting.key, checked === true ? 'true' : 'false')}
                        />
                        <span className="text-sm">{value === 'true' ? t('On') : t('Off')}</span>
                    </div>
                );

            default:
                return (
                    <Input
                        id={setting.key}
                        type="text"
                        value={value}
                        onChange={(e) => updateSetting(setting.key, e.target.value)}
                    />
                );
        }
    };

    const groupTitles: { [key: string]: string } = {
        general: 'General Settings',
        jewish_calendar: 'Jewish Calendar Settings',
        templates: 'Template Settings',
        integrations: 'Integrations',
        content: 'Website Content',
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Settings')} />

            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                <div className="flex items-center gap-4">
                    <div className="p-2 bg-blue-50 dark:bg-blue-900/20 rounded-lg">
                        <SettingsIcon className="h-6 w-6 text-blue-600 dark:text-blue-400" />
                    </div>
                    <div>
                        <h1 className="text-2xl font-bold text-gray-900 dark:text-gray-100">{t('Portal Settings')}</h1>
                        <p className="text-gray-600 dark:text-gray-400">{t('Configure portal behavior and preferences')}</p>
                    </div>
                </div>

                <p className="text-sm text-gray-600 dark:text-gray-400">
                    {t('Email server and membership dues settings have their own pages:')}{' '}
                    {OTHER_PAGES.filter((page) => isModuleOn(page.module)).map((page, index) => (
                        <React.Fragment key={page.href}>
                            {index > 0 && ' · '}
                            <Link href={page.href} className="text-blue-600 hover:underline">{t(page.title)}</Link>
                        </React.Fragment>
                    ))}
                </p>

                <form onSubmit={handleSubmit} className="space-y-6">
                    {Object.entries(initialSettings).map(([group, groupSettings]) => (
                        <div
                            key={group}
                            className="bg-white dark:bg-black rounded-lg border border-gray-200 dark:border-gray-700 p-6 shadow-sm"
                        >
                            <h2 className="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">
                                {t(groupTitles[group] ?? humanize(group))}
                            </h2>
                            
                            <div className="space-y-6">
                                {groupSettings.map((setting, index) => {
                                    const subsection = subsectionFor(setting.key);
                                    const startsSubsection = subsection && subsection !== subsectionFor(groupSettings[index - 1]?.key ?? '');

                                    return (
                                        <React.Fragment key={setting.key}>
                                            {startsSubsection && (
                                                <div className={index > 0 ? 'border-t border-gray-200 pt-6 dark:border-gray-700' : undefined}>
                                                    <h3 className="text-base font-semibold text-gray-900 dark:text-gray-100">{t(subsection.title)}</h3>
                                                    {subsection.help && (
                                                        <p className="text-sm text-gray-500 dark:text-gray-400">{t(subsection.help)}</p>
                                                    )}
                                                </div>
                                            )}
                                            <div className="space-y-2">
                                                <Label htmlFor={setting.key}>
                                                    {t(SETTING_LABELS[setting.key]?.label ?? humanize(setting.key))}
                                                </Label>
                                                {renderSettingInput(setting)}
                                                {(SETTING_LABELS[setting.key]?.help ?? setting.description) && (
                                                    <p className="text-sm text-gray-500 dark:text-gray-400">
                                                        {t(SETTING_LABELS[setting.key]?.help ?? setting.description ?? '')}
                                                    </p>
                                                )}
                                                {errors[`settings.${setting.key}`] && (
                                                    <p className="text-sm text-red-600">
                                                        {errors[`settings.${setting.key}`]}
                                                    </p>
                                                )}
                                            </div>
                                        </React.Fragment>
                                    );
                                })}
                            </div>
                        </div>
                    ))}

                    <div className="flex justify-end gap-4">
                        <Button type="submit" disabled={processing}>
                            <Save className="h-4 w-4 me-2" />
                            {processing ? 'Saving...' : 'Save Settings'}
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
