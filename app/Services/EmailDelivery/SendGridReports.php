<?php

namespace App\Services\EmailDelivery;

use Illuminate\Http\Request;

/** SendGrid sends many events per request, signed with a key pair whose public half we hold. */
class SendGridReports implements ProviderReports
{
    public function signed(Request $request): bool
    {
        $key = DeliverySettings::webhookKey('sendgrid');
        $signature = base64_decode((string) $request->header('X-Twilio-Email-Event-Webhook-Signature'), true);
        $timestamp = (string) $request->header('X-Twilio-Email-Event-Webhook-Timestamp');

        if ($key === '' || ! $signature || $timestamp === '') {
            return false;
        }

        // SendGrid shows the key without the PEM lines that OpenSSL needs.
        $publicKey = openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n".chunk_split($key, 64, "\n")."-----END PUBLIC KEY-----\n");

        return $publicKey !== false
            && openssl_verify($timestamp.$request->getContent(), $signature, $publicKey, OPENSSL_ALGO_SHA256) === 1;
    }

    public function read(Request $request): array
    {
        $events = json_decode($request->getContent(), true);
        $reports = [];

        foreach (is_array($events) ? $events : [] as $event) {
            if (! is_array($event) || ! is_string($event['email'] ?? null)) {
                continue;
            }

            $type = match ($event['event'] ?? null) {
                'delivered' => DeliveryReport::DELIVERED,
                // "blocked" is a refusal that may not last, such as a full mailbox or a spam filter.
                'bounce' => ($event['type'] ?? null) === 'blocked' ? DeliveryReport::FAILED : DeliveryReport::BOUNCED,
                'dropped' => ($event['reason'] ?? null) === 'Bounced Address' ? DeliveryReport::BOUNCED : DeliveryReport::FAILED,
                // Apple Mail opens every email itself, read or not.
                'open' => ($event['sg_machine_open'] ?? false) ? null : DeliveryReport::OPENED,
                'click' => DeliveryReport::CLICKED,
                'spamreport' => DeliveryReport::COMPLAINED,
                default => null,
            };

            if ($type !== null) {
                $token = $event['delivery'] ?? null;
                $reason = $event['reason'] ?? null;
                $reports[] = new DeliveryReport($type, $event['email'], is_string($token) ? $token : null, is_string($reason) ? $reason : null);
            }
        }

        return $reports;
    }
}
