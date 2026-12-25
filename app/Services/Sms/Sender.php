<?php

namespace App\Services\Sms;

use App\Models\SmsMessage;
use Illuminate\Support\Str;

/**
 * Hands queued texts to Twilio. Each one is claimed before it goes out, so two runs can't both send it, and checked
 * again for consent, since the member may have opted out while it waited.
 */
class Sender
{
    /** News for tonight is no use the day after, as when Twilio was turned off for a while. */
    private const MAX_WAIT_HOURS = 24;

    /** The command runs every minute, so the rest of a long queue goes out in the next run. */
    private const MAX_RUN_SECONDS = 50;

    public function __construct(private readonly Consents $consents, private readonly TwilioClient $twilio) {}

    /** @return array{sent: int, skipped: int, failed: int} */
    public function run(): array
    {
        $result = ['sent' => 0, 'skipped' => 0, 'failed' => 0];
        $stopAt = now()->addSeconds(self::MAX_RUN_SECONDS);

        while (SmsSettings::ready() && SmsSettings::quietUntil() === null && now()->lt($stopAt) && $message = $this->claim()) {
            $status = $this->deliver($message);

            if ($status === SmsMessage::QUEUED) {
                break;
            }

            $result[match ($status) {
                SmsMessage::SENT => 'sent',
                SmsMessage::SKIPPED => 'skipped',
                default => 'failed',
            }]++;
        }

        return $result;
    }

    private function claim(): ?SmsMessage
    {
        while ($message = SmsMessage::where('status', SmsMessage::QUEUED)->orderBy('id')->first()) {
            if (SmsMessage::whereKey($message->id)->where('status', SmsMessage::QUEUED)->update(['status' => SmsMessage::SENDING])) {
                return $message->refresh();
            }
        }

        return null;
    }

    /** @return string the text's new status; queued when Twilio wants us to slow down */
    private function deliver(SmsMessage $message): string
    {
        if ($message->created_at->lt(now()->subHours(self::MAX_WAIT_HOURS))) {
            return $this->finish($message, SmsMessage::SKIPPED, __('It waited more than 24 hours, so it was not sent.'));
        }

        if ($this->consents->phoneFor($message->member) !== $message->phone) {
            return $this->finish($message, SmsMessage::SKIPPED, __('The member no longer agrees to texts at this number.'));
        }

        try {
            $sid = $this->twilio->send($message);
        } catch (TwilioException $e) {
            if ($e->tooFast()) {
                return $this->finish($message, SmsMessage::QUEUED);
            }

            if ($e->optedOut()) {
                $this->consents->stop($message->phone);

                return $this->finish($message, SmsMessage::SKIPPED, $e->getMessage());
            }

            return $this->finish($message, SmsMessage::FAILED, $e->getMessage());
        }

        SmsMessage::whereKey($message->id)->update(['twilio_sid' => $sid, 'sent_at' => now()]);

        return $this->finish($message, SmsMessage::SENT);
    }

    private function finish(SmsMessage $message, string $status, ?string $error = null): string
    {
        // Twilio's delivery report can get here first. It knows more, so it stays.
        SmsMessage::whereKey($message->id)->where('status', SmsMessage::SENDING)
            ->update(['status' => $status, 'error' => $error === null ? null : Str::limit($error, 250, '')]);

        return $status;
    }
}
