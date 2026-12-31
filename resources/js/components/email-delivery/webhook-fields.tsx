import SecretInput from '@/components/secret-input';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/hooks/use-translation';

interface Props {
    provider: 'mailgun' | 'sendgrid';
    webhookUrl: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
}

const TEXT = {
    mailgun: {
        label: 'HTTP webhook signing key',
        help: 'In Mailgun, add this address as a webhook for delivered, permanent failure, spam complaint, opened and clicked events. The signing key is under API Security.',
    },
    sendgrid: {
        label: 'Webhook verification key',
        help: 'In SendGrid, open Mail Settings, Event Webhook, and add this address for the delivered, dropped, bounced, opened, clicked and spam report events. Turn on Signed Event Webhook and copy its verification key here.',
    },
};

/** Sets up a provider's delivery reports: the address to give it, and the key it signs with. */
export default function WebhookFields({ provider, webhookUrl, value, onChange, error }: Readonly<Props>) {
    const { t } = useTranslation();
    const id = `${provider}_webhook_key`;

    return (
        <div className="space-y-4 rounded-lg border p-4">
            <div>
                <h4 className="font-medium">{t('Delivery reports')}</h4>
                <p className="text-sm text-muted-foreground">{t(TEXT[provider].help)}</p>
            </div>
            <div className="space-y-2">
                <Label htmlFor={`${id}_url`}>{t('Webhook address')}</Label>
                <Input id={`${id}_url`} dir="ltr" readOnly value={webhookUrl} onFocus={(e) => e.target.select()} />
            </div>
            <div className="space-y-2">
                <Label htmlFor={id}>{t(TEXT[provider].label)}</Label>
                {/* SendGrid's key is a public one, so there is nothing to hide. */}
                {provider === 'mailgun' ? (
                    <SecretInput id={id} value={value} onChange={onChange} />
                ) : (
                    <Input id={id} dir="ltr" value={value} onChange={(e) => onChange(e.target.value)} />
                )}
                {error && <p className="text-sm text-red-600">{error}</p>}
            </div>
        </div>
    );
}
