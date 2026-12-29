<?php

namespace App\Services\Sms;

use App\Models\SmsMessage;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/** The only class that talks to Twilio: sends a text, and checks that a webhook came from Twilio. */
class TwilioClient
{
    private const URL = 'https://api.twilio.com/2010-04-01/Accounts/%s/Messages.json';

    /** Twilio's codes that the office can act on. Others show the code. */
    private const ERRORS = [
        21211 => 'This is not a phone number that can be texted.',
        21610 => 'This phone texted STOP.',
        21614 => 'This is not a mobile number.',
        30003 => 'The phone is off or out of reach.',
        30005 => 'The number is not in use.',
        30006 => 'This is a landline, or its carrier does not take texts.',
        30007 => 'The carrier blocked it as spam.',
        30034 => 'The carrier blocked it because your number is not registered (A2P 10DLC) with Twilio yet.',
    ];

    /**
     * @return string Twilio's ID for the text
     *
     * @throws TwilioException
     */
    public function send(SmsMessage $message): string
    {
        $from = SmsSettings::from();

        try {
            $response = Http::withBasicAuth(SmsSettings::accountSid(), SmsSettings::authToken())
                ->asForm()->connectTimeout(5)->timeout(20)
                ->post(sprintf(self::URL, rawurlencode(SmsSettings::accountSid())), array_filter([
                    'To' => $message->phone,
                    'Body' => $message->body,
                    SmsSettings::usesMessagingService() ? 'MessagingServiceSid' : 'From' => $from,
                    'StatusCallback' => $this->statusUrl($message),
                ]));
        } catch (ConnectionException) {
            // Not tried again: it may have gone out before the connection dropped.
            throw new TwilioException(__('Twilio did not answer, so this may or may not have been sent.'));
        }

        if ($response->failed() || ! $response->json('sid')) {
            $code = $response->json('code');

            throw new TwilioException(
                self::explain($code) ?? $response->json('message') ?? "Twilio answered with HTTP {$response->status()}.",
                $code === null ? null : (int) $code,
                $response->status(),
            );
        }

        return $response->json('sid');
    }

    public static function explain(int|string|null $code): ?string
    {
        return isset(self::ERRORS[(int) $code]) ? __(self::ERRORS[(int) $code]) : null;
    }

    /** Whether a webhook was signed with our auth token (twilio.com/docs/usage/webhooks/webhooks-security). */
    public function signed(Request $request): bool
    {
        $token = SmsSettings::authToken();

        if ($token === '') {
            return false;
        }

        // Read as sent: middleware trims the parsed input, and the signature covers every space.
        parse_str($request->getContent(), $fields);
        ksort($fields, SORT_STRING);
        $signedFields = '';
        foreach ($fields as $name => $value) {
            $signedFields .= $name.(is_string($value) ? $value : '');
        }

        // Behind a proxy the request can look like http although Twilio called https.
        $path = $request->getRequestUri();
        foreach (array_unique([$request->getSchemeAndHttpHost().$path, url($path), rtrim((string) config('app.url'), '/').$path]) as $url) {
            $expected = base64_encode(hash_hmac('sha1', $url.$signedFields, $token, true));

            if (hash_equals($expected, (string) $request->header('X-Twilio-Signature'))) {
                return true;
            }
        }

        return false;
    }

    /** Null on a local install, since Twilio refuses a text whose report address it can't reach. */
    private function statusUrl(SmsMessage $message): ?string
    {
        $url = route('webhooks.twilio.status', $message->id);
        $host = (string) parse_url($url, PHP_URL_HOST);

        return ! str_contains($host, '.') || filter_var($host, FILTER_VALIDATE_IP) || preg_match('/\.(test|local|localhost)$/', $host) ? null : $url;
    }
}
