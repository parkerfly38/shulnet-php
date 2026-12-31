<?php

namespace App\Services\EmailDelivery;

use App\Models\EmailSetting;

/** The delivery report settings, edited under Email Settings. */
class DeliverySettings
{
    public const TRACKING = 'track_opens_clicks';

    /** Provider => [its report reader, the setting that holds its webhook key]. */
    public const PROVIDERS = [
        'mailgun' => [MailgunReports::class, 'mailgun_webhook_signing_key'],
        'sendgrid' => [SendGridReports::class, 'sendgrid_webhook_public_key'],
    ];

    public static function webhookKey(string $provider): string
    {
        return preg_replace('/\s+/', '', (string) EmailSetting::get(self::PROVIDERS[$provider][1]));
    }

    /** Whether the provider in use can tell us what became of an email. */
    public static function reporting(): bool
    {
        $provider = EmailSetting::get('provider');

        return isset(self::PROVIDERS[$provider]) && self::webhookKey($provider) !== '';
    }

    public static function tracking(): bool
    {
        return EmailSetting::get(self::TRACKING) === '1';
    }

    /** @return array<string, string> provider => the address to give it */
    public static function webhookUrls(): array
    {
        return collect(self::PROVIDERS)->map(fn ($_, string $provider) => route('webhooks.email', $provider))->all();
    }
}
