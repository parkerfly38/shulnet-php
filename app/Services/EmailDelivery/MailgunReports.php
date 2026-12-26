<?php

namespace App\Services\EmailDelivery;

use Illuminate\Http\Request;

/** Mailgun sends one event per request, signed with the account's HTTP webhook signing key. */
class MailgunReports implements ProviderReports
{
    /** Mailgun's own code for an address on its bounce list. */
    private const PREVIOUSLY_BOUNCED = 605;

    public function signed(Request $request): bool
    {
        $key = DeliverySettings::webhookKey('mailgun');
        $signature = $this->body($request)['signature'] ?? null;

        if ($key === '' || ! is_array($signature)) {
            return false;
        }

        foreach (['timestamp', 'token', 'signature'] as $part) {
            if (! is_scalar($signature[$part] ?? null)) {
                return false;
            }
        }

        return hash_equals(hash_hmac('sha256', $signature['timestamp'].$signature['token'], $key), (string) $signature['signature']);
    }

    public function read(Request $request): array
    {
        $event = $this->body($request)['event-data'] ?? null;

        if (! is_array($event) || ! is_string($event['recipient'] ?? null)) {
            return [];
        }

        $type = match ($event['event'] ?? null) {
            'delivered' => DeliveryReport::DELIVERED,
            'failed' => $this->failure($event),
            'opened' => DeliveryReport::OPENED,
            'clicked' => DeliveryReport::CLICKED,
            'complained' => DeliveryReport::COMPLAINED,
            default => null,
        };

        if ($type === null) {
            return [];
        }

        $token = $event['user-variables']['delivery'] ?? null;
        $status = is_array($event['delivery-status'] ?? null) ? $event['delivery-status'] : [];
        $reason = ($status['message'] ?? '') ?: ($status['description'] ?? '') ?: ($event['reason'] ?? null);

        return [new DeliveryReport($type, $event['recipient'], is_string($token) ? $token : null, is_string($reason) ? $reason : null)];
    }

    /** Null while Mailgun is still trying. */
    private function failure(array $event): ?string
    {
        if (($event['severity'] ?? null) !== 'permanent') {
            return null;
        }

        $status = is_array($event['delivery-status'] ?? null) ? $event['delivery-status'] : [];
        // 5.1.x is the standard code for a bad address (RFC 3463).
        $text = implode(' ', array_filter([$status['enhanced-code'] ?? null, $status['message'] ?? null, $status['description'] ?? null], is_string(...)));

        $badAddress = in_array($event['reason'] ?? null, ['bounce', 'suppress-bounce'], true)
            || (int) ($status['code'] ?? 0) === self::PREVIOUSLY_BOUNCED
            || preg_match('/(?<![\d.])5\.1\.\d+(?![\d.])/', $text) === 1;

        return $badAddress ? DeliveryReport::BOUNCED : DeliveryReport::FAILED;
    }

    private function body(Request $request): array
    {
        $body = json_decode($request->getContent(), true);

        return is_array($body) ? $body : [];
    }
}
