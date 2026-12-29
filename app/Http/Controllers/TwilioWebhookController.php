<?php

namespace App\Http\Controllers;

use App\Models\SmsMessage;
use App\Services\Sms\Consents;
use App\Services\Sms\PhoneNumber;
use App\Services\Sms\TwilioClient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** What Twilio tells us: a member texted us, or a text we sent was delivered or not. */
class TwilioWebhookController extends Controller
{
    /** The words carriers and Twilio treat as opting out. */
    private const STOP_WORDS = ['STOP', 'STOPALL', 'STOP ALL', 'UNSUBSCRIBE', 'CANCEL', 'END', 'QUIT', 'REVOKE', 'OPTOUT', 'OPT OUT'];

    private const START_WORDS = ['START', 'UNSTOP'];

    public function __construct(private readonly TwilioClient $twilio, private readonly Consents $consents) {}

    /** Twilio sends its own replies to STOP and START, so this answers with none. */
    public function incoming(Request $request): Response
    {
        abort_unless($this->twilio->signed($request), 403);

        if ($phone = PhoneNumber::normalize($request->input('From'))) {
            match ($this->keyword($request, $phone)) {
                'STOP' => $this->consents->stop($phone),
                'START' => $this->consents->start($phone),
                default => null,
            };
        }

        return response('<?xml version="1.0" encoding="UTF-8"?><Response/>', 200, ['Content-Type' => 'text/xml']);
    }

    /** Reports can arrive out of order, and before we have stored Twilio's answer to our request. */
    public function status(Request $request, int $id): Response
    {
        abort_unless($this->twilio->signed($request), 403);
        $smsMessage = SmsMessage::findOrFail($id);

        $status = match ($request->input('MessageStatus')) {
            'delivered', 'read' => SmsMessage::DELIVERED,
            'undelivered' => SmsMessage::UNDELIVERED,
            'failed' => SmsMessage::FAILED,
            default => null,
        };

        if ($status !== null) {
            $code = $request->input('ErrorCode');

            SmsMessage::whereKey($smsMessage->id)
                ->where(fn (Builder $q) => $q->whereIn('status', [SmsMessage::SENDING, SmsMessage::SENT])
                    // We gave up waiting for an answer, but Twilio had it after all.
                    ->orWhere(fn (Builder $q) => $q->where('status', SmsMessage::FAILED)->whereNull('twilio_sid')))
                ->update([
                    'status' => $status,
                    'twilio_sid' => $request->input('MessageSid'),
                    'error' => $status === SmsMessage::DELIVERED ? null : (TwilioClient::explain($code) ?? ($code ? "Twilio error {$code}" : null)),
                    'sent_at' => $smsMessage->sent_at ?? now(),
                ]);
        }

        return response()->noContent();
    }

    /** STOP, START or null. The word must be the whole message. */
    private function keyword(Request $request, string $phone): ?string
    {
        // Set when the Twilio account has its own list of keywords.
        if ($type = $request->input('OptOutType')) {
            return in_array($type, ['STOP', 'START'], true) ? $type : null;
        }

        $text = strtoupper(trim(preg_replace('/[^\p{L}]+/u', ' ', (string) $request->input('Body'))));

        return match (true) {
            in_array($text, self::STOP_WORDS, true) => 'STOP',
            in_array($text, self::START_WORDS, true) => 'START',
            // Twilio also lifts a STOP on YES. Otherwise it is just an answer to something the office asked.
            $text === 'YES' && $this->consents->isStopped($phone) => 'START',
            default => null,
        };
    }
}
